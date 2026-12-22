<?php

namespace App\Services;

use App\Models\LampiranLaporan;
use App\Models\Laporan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PBI-18 · Layanan pembuatan draf, unggah lampiran privat, dan pengajuan laporan kebutuhan.
 */
class LayananLaporan
{
    /**
     * PSKE-115 & PSKE-116 · Simpan laporan baru berstatus DRAF beserta item komoditas
     * dan lampiran opsional. `kode_wilayah` selalu diambil dari penugasan akun pelapor.
     *
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $berkasLampiran
     */
    public function buatDraf(User $pelapor, array $data, array $berkasLampiran = []): Laporan
    {
        $kodeWilayah = trim((string) $pelapor->kode_wilayah);
        if ($kodeWilayah === '') {
            throw ValidationException::withMessages([
                'laporan' => 'Akun Anda belum ditugaskan ke wilayah.',
            ]);
        }

        $pathTersimpan = [];

        try {
            return DB::transaction(function () use ($pelapor, $kodeWilayah, $data, $berkasLampiran, &$pathTersimpan): Laporan {
                $laporan = Laporan::create([
                    'kode_laporan' => $this->buatKodeLaporan(),
                    'pelapor_id' => $pelapor->id,
                    'kode_wilayah' => $kodeWilayah,
                    'jenis' => $data['jenis'],
                    'urgensi' => $data['urgensi'],
                    'deskripsi' => $data['deskripsi'] ?? null,
                    'status' => Laporan::STATUS_DRAF,
                    'dibuat_pada' => now(),
                ]);

                foreach ($data['detail'] as $item) {
                    $laporan->detail()->create([
                        'komoditas_id' => (int) $item['komoditas_id'],
                        'jumlah_dibutuhkan' => $item['jumlah_dibutuhkan'],
                        'stok_dilaporkan' => $item['stok_dilaporkan'] ?? null,
                    ]);
                }

                $pathTersimpan = $this->simpanLampiran($laporan, $berkasLampiran);

                return $laporan;
            });
        } catch (\Throwable $e) {
            if ($pathTersimpan !== []) {
                Storage::disk(LampiranLaporan::DISK)->delete($pathTersimpan);
            }

            throw $e;
        }
    }

    /**
     * PSKE-116 · Simpan berkas lampiran PDF/JPG ke disk privat dan catat di `lampiran_laporan`.
     *
     * @param  list<UploadedFile>  $berkasLampiran
     * @return list<string>
     */
    public function simpanLampiran(Laporan $laporan, array $berkasLampiran): array
    {
        $pathTersimpan = [];
        $disk = Storage::disk(LampiranLaporan::DISK);

        foreach ($berkasLampiran as $berkas) {
            if (! $berkas instanceof UploadedFile) {
                continue;
            }

            $ekstensi = strtolower($berkas->getClientOriginalExtension() ?: $berkas->extension() ?: 'bin');
            $namaAman = Str::slug(pathinfo($berkas->getClientOriginalName(), PATHINFO_FILENAME));
            $namaBerkas = ($namaAman !== '' ? $namaAman : 'lampiran').'-'.Str::lower(Str::random(6)).'.'.$ekstensi;
            $path = $disk->putFileAs("lampiran-laporan/{$laporan->id}", $berkas, $namaBerkas);

            if ($path === false) {
                throw new \RuntimeException('Gagal menyimpan berkas lampiran ke penyimpanan privat.');
            }

            $pathTersimpan[] = $path;

            $laporan->lampiran()->create([
                'path_file' => $path,
                'jenis_file' => $berkas->getClientMimeType() ?: $ekstensi,
                'diunggah_pada' => now(),
            ]);
        }

        return $pathTersimpan;
    }

    /**
     * PSKE-117 · Ajukan laporan DRAF menjadi DIAJUKAN dan kunci dari pengubahan.
     * Mengembalikan false jika laporan sudah bukan DRAF atau tidak memiliki item komoditas > 0.
     */
    public function ajukan(Laporan $laporan): bool
    {
        return DB::transaction(function () use ($laporan): bool {
            $terkunci = Laporan::whereKey($laporan->id)->lockForUpdate()->first();
            if (! $terkunci || ! $terkunci->masihDraf()) {
                return false;
            }

            $punyaItemValid = $terkunci->detail()
                ->where('jumlah_dibutuhkan', '>', 0)
                ->exists();

            if (! $punyaItemValid) {
                throw ValidationException::withMessages([
                    'laporan' => 'Laporan minimal harus memiliki satu item komoditas dengan jumlah lebih dari 0 sebelum diajukan.',
                ]);
            }

            $terkunci->update([
                'status' => Laporan::STATUS_DIAJUKAN,
                'diajukan_pada' => now(),
            ]);

            return true;
        });
    }

    /**
     * Hasilkan kode laporan unik berformat `LPR-YYYYMMDD-XXXXX`.
     */
    public function buatKodeLaporan(): string
    {
        $tanggal = now()->format('Ymd');

        do {
            $kode = sprintf('LPR-%s-%s', $tanggal, Str::upper(Str::random(5)));
        } while (Laporan::where('kode_laporan', $kode)->exists());

        return $kode;
    }
}
