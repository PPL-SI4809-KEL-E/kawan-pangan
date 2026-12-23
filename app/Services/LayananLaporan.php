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
use RuntimeException;
use Throwable;

/**
 * PBI-18 / PSKE-94 · Buat dan ajukan laporan kebutuhan oleh Kepala Wilayah.
 */
class LayananLaporan
{
    /**
     * Simpan laporan DRAF. Wilayah selalu diambil dari penugasan akun, bukan dari isian form.
     *
     * @param  array{jenis: string, urgensi: string, deskripsi?: ?string, detail: list<array<string, mixed>>}  $data
     * @param  list<UploadedFile>  $lampiran
     */
    public function buatDraf(User $pelapor, array $data, array $lampiran = []): Laporan
    {
        $tersimpan = [];

        try {
            return DB::transaction(function () use ($pelapor, $data, $lampiran, &$tersimpan): Laporan {
                $laporan = Laporan::create([
                    'kode_laporan' => $this->kodeLaporanUnik(),
                    'pelapor_id' => $pelapor->id,
                    'kode_wilayah' => trim((string) $pelapor->kode_wilayah),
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

                foreach ($lampiran as $berkas) {
                    $path = $berkas->store("lampiran-laporan/{$laporan->id}", LampiranLaporan::DISK);
                    if ($path === false) {
                        throw new RuntimeException('Gagal menyimpan lampiran laporan.');
                    }
                    $tersimpan[] = $path;
                    $laporan->lampiran()->create([
                        'path_file' => $path,
                        'jenis_file' => $berkas->getMimeType(),
                        'diunggah_pada' => now(),
                    ]);
                }

                return $laporan;
            });
        } catch (Throwable $e) {
            // Berkas tidak ikut rollback database, jadi dibersihkan di sini.
            Storage::disk(LampiranLaporan::DISK)->delete($tersimpan);

            throw $e;
        }
    }

    /**
     * Ajukan laporan DRAF ke Badan Resmi. Baris dikunci supaya klik ganda tidak mengajukan dua kali.
     */
    public function ajukan(Laporan $laporan): Laporan
    {
        return DB::transaction(function () use ($laporan): Laporan {
            $terkunci = Laporan::whereKey($laporan->id)->lockForUpdate()->firstOrFail();

            if (! $terkunci->masihDraf()) {
                throw ValidationException::withMessages([
                    'laporan' => ["Laporan berstatus {$terkunci->labelStatus()} tidak bisa diajukan lagi."],
                ]);
            }

            if (! $terkunci->detail()->where('jumlah_dibutuhkan', '>', 0)->exists()) {
                throw ValidationException::withMessages([
                    'laporan' => ['Isi minimal satu item komoditas sebelum mengajukan laporan.'],
                ]);
            }

            $terkunci->update([
                'status' => Laporan::STATUS_DIAJUKAN,
                'diajukan_pada' => now(),
            ]);

            return $terkunci;
        });
    }

    private function kodeLaporanUnik(): string
    {
        do {
            $kode = sprintf('LPR-%s-%s', now()->format('Ymd'), Str::upper(Str::random(5)));
        } while (Laporan::where('kode_laporan', $kode)->exists());

        return $kode;
    }
}
