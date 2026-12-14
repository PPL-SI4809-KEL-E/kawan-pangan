<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Gudang;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LayananRencanaPengiriman
{
    public const PREFIX_RESI = 'KP';

    /**
     * Pastikan laporan kebutuhan tersedia dan sudah berstatus DIVERIFIKASI
     * sebelum dijadikan sumber rencana pengiriman.
     */
    public function validasiLaporanTerverifikasi(Laporan|int $laporan): Laporan
    {
        $modelLaporan = $laporan instanceof Laporan
            ? $laporan
            : Laporan::find($laporan);

        if ($modelLaporan === null) {
            throw ValidationException::withMessages([
                'laporan_id' => ['Laporan kebutuhan tidak ditemukan.'],
            ]);
        }

        if ($modelLaporan->status !== Laporan::STATUS_DIVERIFIKASI) {
            throw ValidationException::withMessages([
                'laporan_id' => ['Rencana pengiriman hanya dapat dibuat dari laporan yang berstatus DIVERIFIKASI.'],
            ]);
        }

        return $modelLaporan;
    }

    /**
     * Pastikan petugas pengiriman adalah akun Badan Resmi yang aktif
     * dan berasal dari instansi yang sama dengan gudang asal.
     */
    public function validasiPetugasInstansi(User|int $petugas, Gudang|int $gudangAsal): User
    {
        $modelGudang = $gudangAsal instanceof Gudang
            ? $gudangAsal
            : Gudang::find($gudangAsal);

        if ($modelGudang === null || ! $modelGudang->aktif) {
            throw ValidationException::withMessages([
                'gudang_asal_id' => ['Gudang asal tidak ditemukan atau sedang tidak aktif.'],
            ]);
        }

        $modelPetugas = $petugas instanceof User
            ? $petugas
            : User::find($petugas);

        if ($modelPetugas === null || $modelPetugas->role !== Role::BadanResmi || $modelPetugas->status !== StatusAkun::Aktif) {
            throw ValidationException::withMessages([
                'petugas_id' => ['Petugas pengiriman harus berupa akun Badan Resmi yang berstatus aktif.'],
            ]);
        }

        if (! $modelPetugas->menguasaiInstansi((int) $modelGudang->instansi_id)) {
            throw ValidationException::withMessages([
                'petugas_id' => ['Petugas pengiriman harus berasal dari instansi yang sama dengan gudang asal.'],
            ]);
        }

        return $modelPetugas;
    }

    /**
     * Hasilkan nomor resi unik berformat KP-YYYYMMDD-XXXXXX yang belum tercatat pada tabel pengiriman.
     */
    public function buatNomorResiUnik(?DateTimeInterface $waktu = null): string
    {
        $tanggal = ($waktu !== null ? Carbon::instance($waktu) : Carbon::now())->format('Ymd');

        do {
            $kodeAcak = Str::upper(Str::random(6));
            $nomorResi = sprintf('%s-%s-%s', self::PREFIX_RESI, $tanggal, $kodeAcak);
        } while (Pengiriman::where('no_resi', $nomorResi)->exists());

        return $nomorResi;
    }
}
