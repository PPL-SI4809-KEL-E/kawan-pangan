<?php

namespace Tests\Feature\Pengiriman;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Cadangan;
use App\Models\DetailPengiriman;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\MutasiStok;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\LayananPengiriman;
use App\Services\LayananPersetujuanPengiriman;
use App\Services\LayananStok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CegahAlokasiGandaMutasiTest extends TestCase
{
    use RefreshDatabase;

    private LayananStok $layananStok;

    private LayananPersetujuanPengiriman $layananPersetujuan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->layananStok = new LayananStok;
        $this->layananPersetujuan = new LayananPersetujuanPengiriman($this->layananStok);
    }

    /**
     * @return array{
     *     instansi: Instansi,
     *     gudang: Gudang,
     *     beras: Komoditas,
     *     stokBeras: Stok,
     *     pengelola: User,
     *     petugas: User,
     *     pengiriman: Pengiriman
     * }
     */
    private function siapkanPengirimanDisetujui(
        string $fisikBeras = '500.000',
        string $jumlahCadangan = '350.000',
    ): array {
        Wilayah::firstOrCreate(['kode' => '32'], ['nama' => 'Jawa Barat', 'kode_induk' => null]);
        Wilayah::firstOrCreate(['kode' => '32.04'], ['nama' => 'Kab. Bandung', 'kode_induk' => '32']);
        Wilayah::firstOrCreate(['kode' => '32.04.12'], ['nama' => 'Dayeuhkolot', 'kode_induk' => '32.04']);

        $instansi = Instansi::create([
            'nama' => 'Bulog Bandung',
            'alamat' => 'Jl. Soekarno Hatta',
            'latitude' => -6.95,
            'longitude' => 107.63,
            'aktif' => true,
        ]);

        $gudang = Gudang::create([
            'kode_gudang' => 'GDG-MUT-01',
            'nama' => 'Gudang Utama Dayeuhkolot',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Raya Dayeuhkolot',
            'latitude' => -6.98,
            'longitude' => 107.62,
            'aktif' => true,
        ]);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);

        $stokBeras = Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => $fisikBeras,
            'mulai_pencatatan_lengkap' => now()->subDays(30)->toDateString(),
            'diperbarui_pada' => now(),
        ]);

        $pengelola = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PENGELOLA,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansi->id,
        ]);

        $petugas = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PETUGAS,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansi->id,
        ]);

        $pengiriman = Pengiriman::create([
            'no_resi' => 'KRM-MUT-001',
            'gudang_asal_id' => $gudang->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $pengelola->id,
            'petugas_id' => $petugas->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'jadwal_berangkat' => now()->addDay(),
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $beras->id,
            'jumlah_dikirim' => $jumlahCadangan,
        ]);

        $pengiriman = $this->layananPersetujuan->setujuiPengiriman($pengiriman, $pengelola);

        return compact('instansi', 'gudang', 'beras', 'stokBeras', 'pengelola', 'petugas', 'pengiriman');
    }

    public function test_mutasi_penyaluran_rusak_dan_penyesuaian_turun_ditolak_jika_melebihi_stok_setelah_persetujuan(): void
    {
        $env = $this->siapkanPengirimanDisetujui(fisikBeras: '500.000', jumlahCadangan: '350.000');

        $percobaan = [
            fn () => $this->layananStok->catatPenyaluran($env['stokBeras'], '150.001', $env['pengelola'], 'REF-SALUR-01'),
            fn () => $this->layananStok->catatRusak($env['stokBeras'], '150.001', $env['pengelola'], 'REF-RUSAK-01'),
            fn () => $this->layananStok->catatPenyesuaian($env['stokBeras'], '-150.001', $env['pengelola'], 'REF-SESUAI-01'),
        ];

        foreach ($percobaan as $eksekusi) {
            try {
                $eksekusi();
                $this->fail('Mutasi keluar melebihi stok tersedia 150.000 seharusnya ditolak.');
            } catch (ValidationException $e) {
                $pesan = implode(' ', $e->errors()['jumlah'] ?? []);
                $this->assertStringContainsString('150.000', $pesan);
                $this->assertStringContainsString('350.000', $pesan);
                $this->assertStringContainsString('dicadangkan', $pesan);
            }
        }

        $this->assertSame('500.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame(0, MutasiStok::where('stok_id', $env['stokBeras']->id)->count());
    }

    public function test_sesuaikan_saldo_turun_di_bawah_cadangan_aktif_ditolak_sedangkan_tepat_batas_diizinkan(): void
    {
        $env = $this->siapkanPengirimanDisetujui(fisikBeras: '500.000', jumlahCadangan: '350.000');

        try {
            $this->layananStok->sesuaikanSaldo($env['stokBeras'], '349.999', $env['pengelola'], 'REF-OPNAME-TOLAK');
            $this->fail('Stock opname di bawah cadangan aktif 350.000 seharusnya ditolak.');
        } catch (ValidationException $e) {
            $pesan = implode(' ', $e->errors()['saldo_setelah'] ?? []);
            $this->assertStringContainsString('150.000', $pesan);
            $this->assertStringContainsString('350.000', $pesan);
            $this->assertStringContainsString('dicadangkan', $pesan);
        }

        $this->assertSame('500.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);

        // Penurunan tepat menyisakan saldo fisik sebesar cadangan aktif (350.000) diizinkan.
        $this->layananStok->sesuaikanSaldo($env['stokBeras'], '350.000', $env['pengelola'], 'REF-OPNAME-PAS');

        $this->assertSame('350.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame('0.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        try {
            $this->layananStok->catatPenyaluran($env['stokBeras'], '0.001', $env['pengelola'], 'REF-SALUR-HABIS');
            $this->fail('Mutasi keluar saat stok tersedia 0.000 seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('jumlah', $e->errors());
        }
    }

    public function test_mutasi_keluar_dalam_batas_stok_tersedia_berhasil_tanpa_mengganggu_cadangan_aktif(): void
    {
        $env = $this->siapkanPengirimanDisetujui(fisikBeras: '500.000', jumlahCadangan: '350.000');

        $this->layananStok->catatPenyaluran($env['stokBeras'], '100.000', $env['pengelola'], 'REF-SALUR-OK');
        $this->assertSame('400.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame('50.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        $this->layananStok->catatRusak($env['stokBeras'], '50.000', $env['pengelola'], 'REF-RUSAK-OK');
        $this->assertSame('350.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame('0.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        try {
            $this->layananStok->catatRusak($env['stokBeras'], '0.001', $env['pengelola'], 'REF-RUSAK-LEBIH');
            $this->fail('Mutasi rusak setelah stok tersedia 0.000 seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('jumlah', $e->errors());
        }
    }

    public function test_mutasi_penerimaan_dan_retur_menambah_stok_tersedia_sehingga_pengiriman_kedua_dapat_disetujui(): void
    {
        $env = $this->siapkanPengirimanDisetujui(fisikBeras: '500.000', jumlahCadangan: '400.000');

        $pengiriman2 = Pengiriman::create([
            'no_resi' => 'KRM-MUT-002',
            'gudang_asal_id' => $env['gudang']->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $env['pengelola']->id,
            'petugas_id' => $env['petugas']->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'jadwal_berangkat' => now()->addDay(),
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman2->id,
            'komoditas_id' => $env['beras']->id,
            'jumlah_dikirim' => '250.000',
        ]);

        try {
            $this->layananPersetujuan->setujuiPengiriman($pengiriman2, $env['pengelola']);
            $this->fail('Pengiriman kedua 250.000 seharusnya ditolak saat stok tersedia masih 100.000.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stok', $e->errors());
        }

        // Mutasi masuk tetap diizinkan dan menambah stok tersedia.
        $this->layananStok->catatPenerimaan($env['stokBeras'], '100.000', $env['pengelola'], 'REF-MASUK-01');
        $this->layananStok->catatRetur($env['stokBeras'], '50.000', $env['pengelola'], 'REF-RETUR-01');

        $this->assertSame('650.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame('250.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        $hasil2 = $this->layananPersetujuan->setujuiPengiriman($pengiriman2, $env['pengelola']);
        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $hasil2->status);
        $this->assertSame('650.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
        $this->assertSame('0.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
    }

    public function test_keberangkatan_pengiriman_pertama_memakai_cadangan_sendiri_dan_tetap_melindungi_cadangan_pengiriman_kedua(): void
    {
        $env = $this->siapkanPengirimanDisetujui(fisikBeras: '500.000', jumlahCadangan: '200.000');

        $pengiriman2 = Pengiriman::create([
            'no_resi' => 'KRM-MUT-003',
            'gudang_asal_id' => $env['gudang']->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $env['pengelola']->id,
            'petugas_id' => $env['petugas']->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'jadwal_berangkat' => now()->addDay(),
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman2->id,
            'komoditas_id' => $env['beras']->id,
            'jumlah_dikirim' => '250.000',
        ]);

        $this->layananPersetujuan->setujuiPengiriman($pengiriman2, $env['pengelola']);
        $this->assertSame('450.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
        $this->assertSame('50.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        // Berangkatkan pengiriman pertama: fisik berkurang 200, cadangan pertama SELESAI, cadangan kedua tetap AKTIF.
        $layananPengiriman = new LayananPengiriman($this->layananStok);
        $layananPengiriman->berangkatkan($env['pengiriman'], $env['petugas'], 'Pintu Muat A');

        $this->assertSame('300.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertDatabaseHas('cadangan', [
            'pengiriman_id' => $env['pengiriman']->id,
            'status' => Cadangan::STATUS_SELESAI,
        ]);
        $this->assertDatabaseHas('cadangan', [
            'pengiriman_id' => $pengiriman2->id,
            'status' => Cadangan::STATUS_AKTIF,
        ]);
        $this->assertSame('250.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
        $this->assertSame('50.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        // Mutasi keluar lain tetap tidak boleh memakan cadangan pengiriman kedua (250.000).
        try {
            $this->layananStok->catatPenyaluran($env['stokBeras'], '50.001', $env['pengelola'], 'REF-SALUR-LAIN');
            $this->fail('Mutasi keluar seharusnya ditolak agar cadangan pengiriman kedua tetap terlindungi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('jumlah', $e->errors());
        }
    }
}
