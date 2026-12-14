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
use Throwable;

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
     * Validasi dan parse jadwal berangkat serta estimasi tiba (opsional).
     * Estimasi tiba, jika diisi, tidak boleh lebih awal dari jadwal berangkat.
     *
     * @return array{jadwal_berangkat: Carbon, estimasi_tiba: Carbon|null}
     */
    public function validasiJadwalPengiriman(
        DateTimeInterface|string $jadwalBerangkat,
        DateTimeInterface|string|null $estimasiTiba = null,
    ): array {
        $berangkat = $this->parseWaktu($jadwalBerangkat, 'jadwal_berangkat', 'Jadwal berangkat tidak valid.');
        $estimasi = null;

        if ($estimasiTiba !== null && (! is_string($estimasiTiba) || trim($estimasiTiba) !== '')) {
            $estimasi = $this->parseWaktu($estimasiTiba, 'estimasi_tiba', 'Estimasi tiba tidak valid.');

            if ($estimasi->lt($berangkat)) {
                throw ValidationException::withMessages([
                    'estimasi_tiba' => ['Estimasi tiba tidak boleh lebih awal daripada jadwal berangkat.'],
                ]);
            }
        }

        return [
            'jadwal_berangkat' => $berangkat,
            'estimasi_tiba' => $estimasi,
        ];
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

    private function parseWaktu(DateTimeInterface|string $nilai, string $namaField, string $pesanError): Carbon
    {
        if ($nilai instanceof DateTimeInterface) {
            return Carbon::instance($nilai);
        }

        $teks = trim($nilai);
        if ($teks === '') {
            throw ValidationException::withMessages([
                $namaField => [$pesanError],
            ]);
        }

        try {
            return Carbon::parse($teks);
        } catch (Throwable) {
            throw ValidationException::withMessages([
                $namaField => [$pesanError],
            ]);
        }
    }
}
