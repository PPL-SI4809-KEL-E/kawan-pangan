<?php

namespace App\Services;

use App\Models\Cadangan;
use App\Models\Checkpoint;
use App\Models\MutasiStok;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Layanan operasional keberangkatan dan pembaruan checkpoint pengiriman (PBI-24 / PSKE-113).
 */
class LayananPengiriman
{
    public function __construct(
        private readonly LayananStok $layananStok,
    ) {}

    /**
     * Berangkatkan pengiriman yang sudah disetujui:
     * kurangi stok fisik gudang asal, selesaikan cadangan aktif, ubah status ke DIKIRIM,
     * dan catat checkpoint awal keberangkatan.
     */
    public function berangkatkan(
        Pengiriman $pengiriman,
        User $petugas,
        ?string $lokasi = null,
        ?string $catatan = null,
    ): Pengiriman {
        $waktu = Carbon::now();

        return DB::transaction(function () use ($pengiriman, $petugas, $lokasi, $catatan, $waktu): Pengiriman {
            /** @var Pengiriman $terkunci */
            $terkunci = Pengiriman::with(['detail', 'gudangAsal'])
                ->whereKey($pengiriman->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($terkunci->status !== Pengiriman::STATUS_DISETUJUI) {
                throw ValidationException::withMessages([
                    'status' => ['Hanya pengiriman berstatus Disetujui yang dapat diberangkatkan.'],
                ]);
            }

            if ($terkunci->detail->isEmpty()) {
                throw ValidationException::withMessages([
                    'detail' => ['Pengiriman tidak memiliki item komoditas untuk diberangkatkan.'],
                ]);
            }

            $komoditasIds = $terkunci->detail
                ->pluck('komoditas_id')
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            $stokTerkunci = Stok::query()
                ->where('gudang_id', $terkunci->gudang_asal_id)
                ->whereIn('komoditas_id', $komoditasIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('komoditas_id');

            // Cadangan ditutup sebelum stok fisik dikurangi supaya jumlah kiriman tidak terpotong dua kali saat status stok dihitung.
            Cadangan::where('pengiriman_id', $terkunci->id)
                ->where('status', Cadangan::STATUS_AKTIF)
                ->update([
                    'status' => Cadangan::STATUS_SELESAI,
                    'selesai_pada' => $waktu,
                ]);

            foreach ($terkunci->detail as $item) {
                /** @var Stok|null $stok */
                $stok = $stokTerkunci->get((int) $item->komoditas_id);

                if (! $stok) {
                    throw ValidationException::withMessages([
                        'stok' => ['Stok komoditas di gudang asal tidak ditemukan.'],
                    ]);
                }

                $this->layananStok->catatMutasiIdempoten(
                    stok: $stok,
                    jenis: MutasiStok::JENIS_PENYALURAN,
                    jumlah: $item->jumlah_dikirim,
                    opsi: [
                        'pencatat' => $petugas,
                        'ref_operasi' => sprintf('KIRIM-%d-%d', $terkunci->id, $item->komoditas_id),
                        'keterangan' => 'Keberangkatan pengiriman '.$terkunci->no_resi,
                        'pengiriman_id' => $terkunci->id,
                        'waktu' => $waktu,
                    ],
                );
            }

            $terkunci->status = Pengiriman::STATUS_DIKIRIM;
            $terkunci->berangkat_pada = $waktu;
            $terkunci->save();

            $lokasiBersih = $lokasi !== null ? trim($lokasi) : '';
            $catatanBersih = $catatan !== null ? trim($catatan) : '';

            Checkpoint::create([
                'pengiriman_id' => $terkunci->id,
                'jenis' => Checkpoint::JENIS_BERANGKAT,
                'lokasi' => $lokasiBersih !== ''
                    ? $lokasiBersih
                    : 'Berangkat dari '.($terkunci->gudangAsal?->nama ?? 'Gudang asal'),
                'waktu' => $waktu,
                'catatan' => $catatanBersih !== '' ? $catatanBersih : null,
                'petugas_id' => $petugas->id,
            ]);

            return $terkunci->fresh(['detail.komoditas', 'checkpoints.petugas', 'gudangAsal', 'wilayahTujuan']);
        });
    }

    /**
     * Catat checkpoint perjalanan atau tiba di tujuan pada pengiriman berstatus DIKIRIM.
     *
     * @param  array{jenis: string, lokasi: string, lat?: mixed, lng?: mixed, catatan?: ?string}  $data
     */
    public function catatCheckpoint(
        Pengiriman $pengiriman,
        User $petugas,
        array $data,
        ?UploadedFile $foto = null,
    ): Checkpoint {
        $jenis = (string) ($data['jenis'] ?? '');
        if (! in_array($jenis, [Checkpoint::JENIS_PERJALANAN, Checkpoint::JENIS_TIBA], true)) {
            throw ValidationException::withMessages([
                'jenis' => ['Jenis checkpoint harus Perjalanan atau Tiba di tujuan.'],
            ]);
        }

        $pathFoto = $foto ? $foto->store("checkpoint-pengiriman/{$pengiriman->id}", 'local') : null;
        $waktu = Carbon::now();

        try {
            return DB::transaction(function () use ($pengiriman, $petugas, $data, $jenis, $pathFoto, $waktu): Checkpoint {
                /** @var Pengiriman $terkunci */
                $terkunci = Pengiriman::whereKey($pengiriman->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($terkunci->status !== Pengiriman::STATUS_DIKIRIM) {
                    throw ValidationException::withMessages([
                        'status' => ['Checkpoint hanya dapat diperbarui saat pengiriman sedang dalam perjalanan.'],
                    ]);
                }

                $lat = isset($data['lat']) && $data['lat'] !== '' && $data['lat'] !== null
                    ? number_format((float) $data['lat'], 7, '.', '')
                    : null;
                $lng = isset($data['lng']) && $data['lng'] !== '' && $data['lng'] !== null
                    ? number_format((float) $data['lng'], 7, '.', '')
                    : null;
                $catatan = isset($data['catatan']) && trim((string) $data['catatan']) !== ''
                    ? trim((string) $data['catatan'])
                    : null;

                $checkpoint = Checkpoint::create([
                    'pengiriman_id' => $terkunci->id,
                    'jenis' => $jenis,
                    'lokasi' => trim((string) $data['lokasi']),
                    'lat' => $lat,
                    'lng' => $lng,
                    'waktu' => $waktu,
                    'foto' => $pathFoto,
                    'catatan' => $catatan,
                    'petugas_id' => $petugas->id,
                ]);

                if ($jenis === Checkpoint::JENIS_TIBA) {
                    $terkunci->status = Pengiriman::STATUS_TIBA;
                    $terkunci->save();
                } else {
                    // Checkpoint dihitung sebagai perubahan terakhir di daftar pengiriman.
                    $terkunci->touch();
                }

                return $checkpoint;
            });
        } catch (\Throwable $e) {
            if ($pathFoto !== null) {
                Storage::disk('local')->delete($pathFoto);
            }

            throw $e;
        }
    }
}
