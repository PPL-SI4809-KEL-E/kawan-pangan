<?php

namespace App\Services;

use App\Enums\StatusAkun;
use App\Models\Cadangan;
use App\Models\DetailPengiriman;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Support\AngkaIndonesia;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LayananPersetujuanPengiriman
{
    public function __construct(protected readonly LayananStok $layananStok = new LayananStok) {}

    /**
     * Setujui rencana pengiriman (DIRENCANAKAN -> DISETUJUI), catat penyetuju dan waktu persetujuan,
     * serta buat baris cadangan berstatus AKTIF per komoditas dalam satu transaksi atomik.
     */
    public function setujuiPengiriman(
        Pengiriman|int $pengiriman,
        User|int $penyetuju,
        ?DateTimeInterface $waktu = null,
    ): Pengiriman {
        $pengirimanId = $pengiriman instanceof Pengiriman
            ? (int) $pengiriman->id
            : $pengiriman;
        $waktuSetuju = $waktu !== null ? Carbon::instance($waktu) : Carbon::now();

        // Dibaca sebelum transaksi: di MySQL, pembacaan biasa pertama di dalam transaksi membekukan data
        // yang terlihat, sehingga cadangan yang baru dibuat persetujuan lain tidak ikut terhitung.
        $komoditasIds = DetailPengiriman::where('pengiriman_id', $pengirimanId)->pluck('komoditas_id')->all();

        return DB::transaction(function () use ($pengirimanId, $penyetuju, $waktuSetuju, $komoditasIds): Pengiriman {
            /** @var Pengiriman|null $terkunci */
            $terkunci = Pengiriman::whereKey($pengirimanId)
                ->lockForUpdate()
                ->first();

            if ($terkunci === null) {
                throw ValidationException::withMessages([
                    'pengiriman_id' => ['Data pengiriman tidak ditemukan.'],
                ]);
            }

            // Kunci stok dulu, baru baca data lain, supaya dua persetujuan bersamaan tidak memakai stok yang sama.
            Stok::where('gudang_id', $terkunci->gudang_asal_id)
                ->whereIn('komoditas_id', $komoditasIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);
            $terkunci->load(['gudangAsal.instansi', 'detail.komoditas']);

            $modelPenyetuju = $this->validasiPenyetuju($penyetuju, $terkunci);
            $this->validasiStatusDanDetail($terkunci);
            $rencanaCadangan = $this->validasiDanKunciStokTersedia($terkunci);

            foreach ($rencanaCadangan as $itemCadangan) {
                Cadangan::create([
                    'stok_id' => $itemCadangan['stok']->id,
                    'pengiriman_id' => $terkunci->id,
                    'jumlah' => $itemCadangan['jumlah'],
                    'status' => Cadangan::STATUS_AKTIF,
                    'dibuat_pada' => $waktuSetuju,
                    'is_contoh' => (bool) $terkunci->is_contoh,
                ]);
            }

            $terkunci->status = Pengiriman::STATUS_DISETUJUI;
            $terkunci->penyetuju_id = $modelPenyetuju->id;
            $terkunci->disetujui_pada = $waktuSetuju;
            $terkunci->save();

            return $terkunci->fresh([
                'gudangAsal.instansi',
                'wilayahTujuan',
                'penyetuju',
                'detail.komoditas',
                'cadangan.stok.komoditas',
            ]) ?? $terkunci;
        });
    }

    /**
     * Pastikan penyetuju adalah Superadmin aktif atau Pengelola Instansi aktif
     * yang berwenang atas gudang asal pengiriman.
     */
    public function validasiPenyetuju(User|int $penyetuju, Pengiriman $pengiriman): User
    {
        $modelPenyetuju = $penyetuju instanceof User
            ? $penyetuju
            : User::find($penyetuju);

        if ($modelPenyetuju === null || $modelPenyetuju->status !== StatusAkun::Aktif) {
            throw ValidationException::withMessages([
                'penyetuju_id' => ['Akun penyetuju tidak ditemukan atau sedang tidak aktif.'],
            ]);
        }

        if ($modelPenyetuju->isSuperadmin()) {
            return $modelPenyetuju;
        }

        if (! $modelPenyetuju->isPengelolaInstansi()) {
            throw ValidationException::withMessages([
                'penyetuju_id' => ['Hanya Pengelola Instansi atau Superadmin yang dapat menyetujui pengiriman.'],
            ]);
        }

        $pengiriman->loadMissing('gudangAsal');
        $instansiGudangId = $pengiriman->gudangAsal?->instansi_id;

        if ($instansiGudangId === null || ! $modelPenyetuju->menguasaiInstansi((int) $instansiGudangId)) {
            throw ValidationException::withMessages([
                'penyetuju_id' => ['Penyetuju hanya dapat menyetujui pengiriman dari gudang milik instansinya.'],
            ]);
        }

        return $modelPenyetuju;
    }

    /**
     * Pastikan pengiriman masih berstatus DIRENCANAKAN, gudang dan instansi asal aktif,
     * memiliki detail komoditas yang valid, dan belum memiliki cadangan stok aktif.
     */
    public function validasiStatusDanDetail(Pengiriman $pengiriman): void
    {
        if ($pengiriman->status !== Pengiriman::STATUS_DIRENCANAKAN) {
            throw ValidationException::withMessages([
                'status' => ['Hanya pengiriman berstatus Direncanakan yang dapat disetujui.'],
            ]);
        }

        $pengiriman->loadMissing(['gudangAsal.instansi', 'detail']);

        if ($pengiriman->gudangAsal === null || ! $pengiriman->gudangAsal->aktif) {
            throw ValidationException::withMessages([
                'gudang_asal_id' => ['Gudang asal pengiriman tidak ditemukan atau sedang tidak aktif.'],
            ]);
        }

        if ($pengiriman->gudangAsal->instansi === null || ! (bool) $pengiriman->gudangAsal->instansi->aktif) {
            throw ValidationException::withMessages([
                'gudang_asal_id' => ['Instansi pemilik gudang asal sedang tidak aktif.'],
            ]);
        }

        if ($pengiriman->detail->isEmpty()) {
            throw ValidationException::withMessages([
                'detail' => ['Pengiriman wajib memiliki minimal satu item komoditas untuk disetujui.'],
            ]);
        }

        foreach ($pengiriman->detail as $item) {
            $jumlah = number_format((float) $item->jumlah_dikirim, 3, '.', '');
            if (bccomp($jumlah, '0.000', 3) <= 0) {
                throw ValidationException::withMessages([
                    'detail' => ['Jumlah dikirim pada setiap komoditas harus lebih besar dari nol.'],
                ]);
            }
        }

        $sudahAdaCadanganAktif = Cadangan::query()
            ->where('pengiriman_id', $pengiriman->id)
            ->aktif()
            ->exists();

        if ($sudahAdaCadanganAktif) {
            throw ValidationException::withMessages([
                'cadangan' => ['Pengiriman ini sudah memiliki cadangan stok aktif.'],
            ]);
        }
    }

    /**
     * Kunci baris stok pada gudang asal untuk setiap komoditas pengiriman secara deterministik
     * dan pastikan stok tersedia mencukupi sebelum cadangan aktif dibuat.
     *
     * @return list<array{stok: Stok, jumlah: string}>
     */
    public function validasiDanKunciStokTersedia(Pengiriman $pengiriman): array
    {
        $pengiriman->loadMissing('detail.komoditas');

        $komoditasIds = $pengiriman->detail
            ->pluck('komoditas_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $stokTerkunci = Stok::query()
            ->where('gudang_id', $pengiriman->gudang_asal_id)
            ->whereIn('komoditas_id', $komoditasIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('komoditas_id');

        $rencanaCadangan = [];
        $pesanError = [];

        foreach ($pengiriman->detail as $item) {
            $komoditasId = (int) $item->komoditas_id;
            $jumlahDiminta = number_format((float) $item->jumlah_dikirim, 3, '.', '');
            /** @var Stok|null $stok */
            $stok = $stokTerkunci->get($komoditasId);
            $namaKomoditas = $item->komoditas?->nama ?? "Komoditas #{$komoditasId}";
            $satuan = $item->komoditas && trim((string) $item->komoditas->satuan) !== ''
                ? ' '.$item->komoditas->satuan
                : '';

            if ($stok === null) {
                $pesanError[] = sprintf(
                    'Stok %s tidak tersedia di gudang asal (dibutuhkan %s%s).',
                    $namaKomoditas,
                    AngkaIndonesia::tampil($jumlahDiminta),
                    $satuan,
                );

                continue;
            }

            $ringkasan = $this->layananStok->ringkasKetersediaanStok($stok);
            if (bccomp($jumlahDiminta, $ringkasan['tersedia'], 3) > 0) {
                $pesanError[] = bccomp($ringkasan['cadangan_aktif'], '0.000', 3) > 0
                    ? sprintf(
                        'Stok tersedia %s (%s%s; %s%s sedang dicadangkan pengiriman aktif) tidak mencukupi untuk menyetujui pengiriman (%s%s).',
                        $namaKomoditas,
                        AngkaIndonesia::tampil($ringkasan['tersedia']),
                        $satuan,
                        AngkaIndonesia::tampil($ringkasan['cadangan_aktif']),
                        $satuan,
                        AngkaIndonesia::tampil($jumlahDiminta),
                        $satuan,
                    )
                    : sprintf(
                        'Stok tersedia %s (%s%s) tidak mencukupi untuk menyetujui pengiriman (%s%s).',
                        $namaKomoditas,
                        AngkaIndonesia::tampil($ringkasan['tersedia']),
                        $satuan,
                        AngkaIndonesia::tampil($jumlahDiminta),
                        $satuan,
                    );

                continue;
            }

            $rencanaCadangan[] = [
                'stok' => $stok,
                'jumlah' => $jumlahDiminta,
            ];
        }

        if ($pesanError !== []) {
            throw ValidationException::withMessages([
                'stok' => $pesanError,
            ]);
        }

        return $rencanaCadangan;
    }
}
