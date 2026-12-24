<?php

namespace App\Services;

use App\Enums\StatusAkun;
use App\Models\Cadangan;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LayananPembatalanPengiriman
{
    public const PANJANG_MAKS_ALASAN = 255;

    /**
     * Batalkan pengiriman (DIRENCANAKAN atau DISETUJUI -> DIBATALKAN) dengan alasan_batal wajib
     * sekaligus melepas seluruh cadangan aktif menjadi BATAL dalam satu transaksi atomik.
     */
    public function batalkanPengiriman(
        Pengiriman|int $pengiriman,
        User|int $pembatal,
        ?string $alasanBatal,
        ?DateTimeInterface $waktu = null,
    ): Pengiriman {
        $alasanBersih = $this->validasiAlasanBatal($alasanBatal);
        $pengirimanId = $pengiriman instanceof Pengiriman
            ? (int) $pengiriman->id
            : $pengiriman;
        $waktuBatal = $waktu !== null ? Carbon::instance($waktu) : Carbon::now();

        return DB::transaction(function () use ($pengirimanId, $pembatal, $alasanBersih, $waktuBatal): Pengiriman {
            /** @var Pengiriman|null $terkunci */
            $terkunci = Pengiriman::with(['gudangAsal.instansi', 'detail.komoditas'])
                ->whereKey($pengirimanId)
                ->lockForUpdate()
                ->first();

            if ($terkunci === null) {
                throw ValidationException::withMessages([
                    'pengiriman_id' => ['Data pengiriman tidak ditemukan.'],
                ]);
            }

            $this->validasiPembatal($pembatal, $terkunci);
            $this->validasiStatusPembatalan($terkunci);
            $this->lepasCadanganAktif($terkunci, $waktuBatal);

            $terkunci->status = Pengiriman::STATUS_DIBATALKAN;
            $terkunci->alasan_batal = $alasanBersih;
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
     * Pastikan pembatal adalah Superadmin aktif atau Pengelola Instansi aktif
     * yang berwenang atas gudang asal pengiriman.
     */
    public function validasiPembatal(User|int $pembatal, Pengiriman $pengiriman): User
    {
        $modelPembatal = $pembatal instanceof User
            ? $pembatal
            : User::find($pembatal);

        if ($modelPembatal === null || $modelPembatal->status !== StatusAkun::Aktif) {
            throw ValidationException::withMessages([
                'pembatal_id' => ['Akun pembatal tidak ditemukan atau sedang tidak aktif.'],
            ]);
        }

        if ($modelPembatal->isSuperadmin()) {
            return $modelPembatal;
        }

        if (! $modelPembatal->isPengelolaInstansi()) {
            throw ValidationException::withMessages([
                'pembatal_id' => ['Hanya Pengelola Instansi atau Superadmin yang dapat membatalkan pengiriman.'],
            ]);
        }

        $pengiriman->loadMissing('gudangAsal');
        $instansiGudangId = $pengiriman->gudangAsal?->instansi_id;

        if ($instansiGudangId === null || ! $modelPembatal->menguasaiInstansi((int) $instansiGudangId)) {
            throw ValidationException::withMessages([
                'pembatal_id' => ['Pembatal hanya dapat membatalkan pengiriman dari gudang milik instansinya.'],
            ]);
        }

        return $modelPembatal;
    }

    /**
     * Normalisasi dan validasi alasan pembatalan pengiriman (wajib diisi, maksimal 255 karakter).
     */
    public function validasiAlasanBatal(?string $alasanBatal): string
    {
        $alasanBersih = trim((string) $alasanBatal);

        if ($alasanBersih === '') {
            throw ValidationException::withMessages([
                'alasan_batal' => ['Alasan pembatalan pengiriman wajib diisi.'],
            ]);
        }

        if (mb_strlen($alasanBersih) > self::PANJANG_MAKS_ALASAN) {
            throw ValidationException::withMessages([
                'alasan_batal' => [sprintf('Alasan pembatalan maksimal %d karakter.', self::PANJANG_MAKS_ALASAN)],
            ]);
        }

        return $alasanBersih;
    }

    /**
     * Pastikan pengiriman masih berstatus DIRENCANAKAN atau DISETUJUI sebelum dibatalkan.
     */
    public function validasiStatusPembatalan(Pengiriman $pengiriman): void
    {
        if ($pengiriman->status === Pengiriman::STATUS_DIBATALKAN) {
            throw ValidationException::withMessages([
                'status' => ['Pengiriman ini sudah dibatalkan sebelumnya.'],
            ]);
        }

        if (! $pengiriman->bisaDibatalkan()) {
            throw ValidationException::withMessages([
                'status' => ['Hanya pengiriman berstatus Direncanakan atau Disetujui yang dapat dibatalkan.'],
            ]);
        }
    }

    /**
     * Kunci baris stok terkait secara deterministik dan lepas seluruh cadangan AKTIF
     * milik pengiriman menjadi BATAL beserta waktu selesai_pada.
     */
    public function lepasCadanganAktif(Pengiriman $pengiriman, Carbon $waktuBatal): int
    {
        $cadanganAktif = Cadangan::query()
            ->where('pengiriman_id', $pengiriman->id)
            ->aktif()
            ->orderBy('stok_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($cadanganAktif->isEmpty()) {
            return 0;
        }

        $stokIds = $cadanganAktif
            ->pluck('stok_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        Stok::query()
            ->whereIn('id', $stokIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        return Cadangan::query()
            ->where('pengiriman_id', $pengiriman->id)
            ->aktif()
            ->update([
                'status' => Cadangan::STATUS_BATAL,
                'selesai_pada' => $waktuBatal,
            ]);
    }
}
