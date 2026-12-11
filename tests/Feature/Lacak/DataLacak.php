<?php

namespace Tests\Feature\Lacak;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Checkpoint;
use App\Models\DetailPengiriman;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\Pengiriman;
use App\Models\User;
use App\Models\Wilayah;

/**
 * Data uji bersama untuk lacak pengiriman publik (PBI-25 · PSKE-143).
 */
trait DataLacak
{
    protected User $petugas;

    protected function buatPengiriman(string $status = Pengiriman::STATUS_DIKIRIM, string $resi = 'KRM-2026-0001'): Pengiriman
    {
        Wilayah::firstOrCreate(['kode' => '32'], ['nama' => 'Jawa Barat', 'kode_induk' => null]);
        Wilayah::firstOrCreate(['kode' => '32.04'], ['nama' => 'Kab. Bandung', 'kode_induk' => '32']);
        Wilayah::firstOrCreate(['kode' => '32.04.12'], ['nama' => 'Dayeuhkolot', 'kode_induk' => '32.04']);

        $instansi = Instansi::firstOrCreate(['nama' => 'Perum BULOG Kanwil Jawa Barat'], [
            'alamat' => 'Jl. Soekarno Hatta', 'latitude' => -6.95, 'longitude' => 107.63,
        ]);

        $gudang = Gudang::firstOrCreate(['kode_gudang' => 'GDG-LACAK-01'], [
            'nama' => 'Gudang Bulog Gedebage',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Gedebage',
            'latitude' => -6.94,
            'longitude' => 107.69,
            'aktif' => true,
        ]);

        $this->petugas = User::where('email', 'budi.petugas@bulog.test')->first() ?? User::factory()->create([
            'name' => 'Budi Santoso Petugas',
            'email' => 'budi.petugas@bulog.test',
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PETUGAS,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansi->id,
        ]);

        $pengiriman = Pengiriman::create([
            'no_resi' => $resi,
            'gudang_asal_id' => $gudang->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $this->petugas->id,
            'penyetuju_id' => $this->petugas->id,
            'petugas_id' => $this->petugas->id,
            'status' => $status,
            'disetujui_pada' => '2026-12-07 08:00:00',
            'jadwal_berangkat' => '2026-12-08 07:00:00',
            'berangkat_pada' => $status === Pengiriman::STATUS_DISETUJUI ? null : '2026-12-08 07:15:00',
            'estimasi_tiba' => '2026-12-08 12:00:00',
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => Komoditas::firstOrCreate(['nama_unik' => 'beras medium'], ['nama' => 'Beras Medium', 'satuan' => 'kg'])->id,
            'jumlah_dikirim' => '2500.500',
        ]);

        return $pengiriman;
    }

    protected function tambahCheckpoint(Pengiriman $pengiriman, string $jenis, string $waktu, string $lokasi): Checkpoint
    {
        return Checkpoint::create([
            'pengiriman_id' => $pengiriman->id,
            'jenis' => $jenis,
            'lokasi' => $lokasi,
            'lat' => '-6.9512345',
            'lng' => '107.6987654',
            'waktu' => $waktu,
            'foto' => 'checkpoint/rahasia-foto.jpg',
            'catatan' => 'Sopir Pak Asep, HP 0812-3456-7890',
            'petugas_id' => $this->petugas->id,
        ]);
    }
}
