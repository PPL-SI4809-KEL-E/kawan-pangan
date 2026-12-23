<?php

namespace App\Services;

use App\Models\Laporan;
use App\Models\Notifikasi;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PBI-20 / PSKE-109 · Verifikasi, tolak, dan tutup laporan kebutuhan oleh pengelola Badan Resmi.
 *
 * Setiap aksi mengunci baris laporan dan memeriksa status asalnya, jadi klik ganda atau
 * dua pengelola yang memproses laporan yang sama tidak saling menimpa.
 */
class LayananVerifikasiLaporan
{
    public function verifikasi(Laporan $laporan, User $verifikator): Laporan
    {
        return $this->ubahStatus($laporan, [Laporan::STATUS_DIAJUKAN], 'diverifikasi', [
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'verifikator_id' => $verifikator->id,
            'diverifikasi_pada' => now(),
        ], 'sudah diverifikasi dan akan ditindaklanjuti');
    }

    public function tolak(Laporan $laporan, User $verifikator, string $alasan): Laporan
    {
        return $this->ubahStatus($laporan, [Laporan::STATUS_DIAJUKAN], 'ditolak', [
            'status' => Laporan::STATUS_DITOLAK,
            'verifikator_id' => $verifikator->id,
            'diverifikasi_pada' => now(),
            'alasan_penolakan' => $alasan,
        ], 'ditolak, lihat alasannya');
    }

    /**
     * Tutup laporan yang sudah diverifikasi tetapi tidak dilanjutkan sampai terpenuhi.
     */
    public function tutup(Laporan $laporan, string $alasan): Laporan
    {
        return $this->ubahStatus($laporan, Laporan::STATUS_BISA_DITUTUP, 'ditutup', [
            'status' => Laporan::STATUS_SELESAI,
            'alasan_penutupan' => $alasan,
        ], 'ditutup, lihat alasannya');
    }

    /**
     * @param  list<string>  $statusAsal
     * @param  array<string, mixed>  $perubahan
     */
    private function ubahStatus(Laporan $laporan, array $statusAsal, string $aksi, array $perubahan, string $pesan): Laporan
    {
        return DB::transaction(function () use ($laporan, $statusAsal, $aksi, $perubahan, $pesan): Laporan {
            $terkunci = Laporan::whereKey($laporan->id)->lockForUpdate()->firstOrFail();

            if (! in_array($terkunci->status, $statusAsal, true)) {
                throw ValidationException::withMessages([
                    'laporan' => ["Laporan berstatus {$terkunci->labelStatus()} tidak bisa {$aksi}."],
                ]);
            }

            if ($aksi === 'ditutup' && $terkunci->pengirimanBerjalan()->exists()) {
                throw ValidationException::withMessages([
                    'laporan' => ['Laporan masih punya pengiriman yang berjalan. Selesaikan atau batalkan dulu pengirimannya.'],
                ]);
            }

            $terkunci->update($perubahan);

            Notifikasi::create([
                'penerima_id' => $terkunci->pelapor_id,
                'jenis' => Notifikasi::JENIS_STATUS_LAPORAN,
                'pesan' => "Laporan {$terkunci->kode_laporan} {$pesan}.",
                'tautan' => route('panel.wilayah.laporan.show', $terkunci, false),
                'dibuat_pada' => now(),
            ]);

            return $terkunci;
        });
    }
}
