<?php

namespace Tests\Feature\Laporan;

use App\Models\DetailLaporan;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\User;
use App\Models\Wilayah;

/**
 * Data uji bersama untuk fitur laporan kebutuhan milik wilayah (PBI-19).
 */
trait DataLaporan
{
    protected function siapkanWilayah(): void
    {
        foreach ([
            ['32', 'Jawa Barat', null],
            ['32.04', 'Kab. Bandung', '32'],
            ['32.04.12', 'Dayeuhkolot', '32.04'],
            ['32.04.13', 'Bojongsoang', '32.04'],
            ['32.73', 'Kota Bandung', '32'],
            ['32.73.01', 'Sukasari', '32.73'],
        ] as [$kode, $nama, $induk]) {
            Wilayah::firstOrCreate(['kode' => $kode], ['nama' => $nama, 'kode_induk' => $induk]);
        }
    }

    protected function kepalaWilayah(string $kode = '32.04.12'): User
    {
        $this->siapkanWilayah();

        return User::factory()->kepalaWilayah($kode)->create();
    }

    protected function komoditas(string $nama = 'Beras Medium', string $satuan = 'kg'): Komoditas
    {
        return Komoditas::firstOrCreate(['nama_unik' => mb_strtolower($nama)], ['nama' => $nama, 'satuan' => $satuan]);
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    protected function buatLaporan(User $pelapor, array $atribut = []): Laporan
    {
        static $urut = 0;
        $urut++;

        $laporan = Laporan::create(array_merge([
            'kode_laporan' => sprintf('LPR-UJI-%04d', $urut),
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => $pelapor->kode_wilayah,
            'jenis' => 'KEKURANGAN_STOK',
            'deskripsi' => 'Stok beras warga menipis.',
            'urgensi' => 'TINGGI',
            'status' => Laporan::STATUS_DRAF,
            'dibuat_pada' => now(),
        ], $atribut));

        DetailLaporan::create([
            'laporan_id' => $laporan->id,
            'komoditas_id' => $this->komoditas()->id,
            'jumlah_dibutuhkan' => '250.500',
            'stok_dilaporkan' => '40',
        ]);

        return $laporan;
    }
}
