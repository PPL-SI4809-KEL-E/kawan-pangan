<?php

namespace Tests\Feature\Pengiriman;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Cadangan;
use App\Models\CakupanGudang;
use App\Models\DetailPengiriman;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\LayananPersetujuanPengiriman;
use App\Services\LayananRekomendasiGudang;
use App\Services\LayananRencanaPengiriman;
use App\Services\LayananStok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CegahAlokasiGandaPengirimanTest extends TestCase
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
     *     minyak: Komoditas,
     *     stokBeras: Stok,
     *     stokMinyak: Stok,
     *     pengelola: User,
     *     petugas: User
     * }
     */
    private function siapkanLingkungan(
        string $fisikBeras = '500.000',
        string $fisikMinyak = '100.000',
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
            'kode_gudang' => 'GDG-ANTI-01',
            'nama' => 'Gudang Utama Dayeuhkolot',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Raya Dayeuhkolot',
            'latitude' => -6.98,
            'longitude' => 107.62,
            'aktif' => true,
        ]);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);
        $minyak = Komoditas::create(['nama' => 'Minyak Goreng', 'satuan' => 'liter']);

        $stokBeras = Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => $fisikBeras,
            'mulai_pencatatan_lengkap' => now()->subDays(30)->toDateString(),
            'diperbarui_pada' => now(),
        ]);

        $stokMinyak = Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $minyak->id,
            'jumlah_fisik_layak' => $fisikMinyak,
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

        return compact(
            'instansi',
            'gudang',
            'beras',
            'minyak',
            'stokBeras',
            'stokMinyak',
            'pengelola',
            'petugas',
        );
    }

    /**
     * @param  list<array{komoditas: Komoditas, jumlah: string}>  $items
     */
    private function buatRencana(
        string $noResi,
        Gudang $gudang,
        User $pengelola,
        User $petugas,
        array $items,
    ): Pengiriman {
        $pengiriman = Pengiriman::create([
            'no_resi' => $noResi,
            'gudang_asal_id' => $gudang->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $pengelola->id,
            'petugas_id' => $petugas->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'jadwal_berangkat' => now()->addDay(),
        ]);

        foreach ($items as $item) {
            DetailPengiriman::create([
                'pengiriman_id' => $pengiriman->id,
                'komoditas_id' => $item['komoditas']->id,
                'jumlah_dikirim' => $item['jumlah'],
            ]);
        }

        return $pengiriman;
    }

    public function test_persetujuan_pengiriman_pertama_langsung_menolak_pengiriman_kedua_yang_melebihi_sisa_tersedia(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '500.000');

        $pengiriman1 = $this->buatRencana('KRM-ANTI-001', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '300.000'],
        ]);
        $pengiriman2 = $this->buatRencana('KRM-ANTI-002', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '300.000'],
        ]);

        $this->layananPersetujuan->setujuiPengiriman($pengiriman1, $env['pengelola']);

        $ringkasan = $this->layananStok->ringkasKetersediaanStok($env['stokBeras']);
        $this->assertSame('500.000', $ringkasan['fisik']);
        $this->assertSame('300.000', $ringkasan['cadangan_aktif']);
        $this->assertSame('200.000', $ringkasan['tersedia']);

        try {
            $this->layananPersetujuan->setujuiPengiriman($pengiriman2, $env['pengelola']);
            $this->fail('Pengiriman kedua seharusnya ditolak karena sisa stok tersedia tinggal 200.000.');
        } catch (ValidationException $e) {
            $pesanStok = implode(' ', $e->errors()['stok'] ?? []);
            $this->assertStringContainsString('200.000', $pesanStok);
            $this->assertStringContainsString('300.000', $pesanStok);
            $this->assertStringContainsString('dicadangkan', $pesanStok);
        }

        $segar2 = $pengiriman2->fresh();
        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $segar2->status);
        $this->assertNull($segar2->penyetuju_id);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $pengiriman2->id)->count());
        $this->assertSame('200.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
    }

    public function test_dua_pengiriman_beruntun_yang_totalnya_masuk_stok_dapat_disetujui_lalu_ketiga_ditolak(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '500.000');

        $pengiriman1 = $this->buatRencana('KRM-ANTI-101', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '200.000'],
        ]);
        $pengiriman2 = $this->buatRencana('KRM-ANTI-102', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '300.000'],
        ]);
        $pengiriman3 = $this->buatRencana('KRM-ANTI-103', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '0.001'],
        ]);

        $this->layananPersetujuan->setujuiPengiriman($pengiriman1, $env['pengelola']);
        $this->assertSame('300.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        $this->layananPersetujuan->setujuiPengiriman($pengiriman2, $env['pengelola']);
        $this->assertSame('500.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
        $this->assertSame('0.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        try {
            $this->layananPersetujuan->setujuiPengiriman($pengiriman3, $env['pengelola']);
            $this->fail('Pengiriman ketiga seharusnya ditolak saat stok tersedia 0.000.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stok', $e->errors());
        }

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $pengiriman3->fresh()->status);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $pengiriman3->id)->count());
    }

    public function test_alokasi_ganda_multi_komoditas_me_rollback_seluruh_pengiriman_kedua_saat_satu_komoditas_habis(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '1000.000', fisikMinyak: '100.000');

        $pengiriman1 = $this->buatRencana('KRM-ANTI-201', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '200.000'],
            ['komoditas' => $env['minyak'], 'jumlah' => '80.000'],
        ]);
        $pengiriman2 = $this->buatRencana('KRM-ANTI-202', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '100.000'],
            ['komoditas' => $env['minyak'], 'jumlah' => '30.000'],
        ]);

        $this->layananPersetujuan->setujuiPengiriman($pengiriman1, $env['pengelola']);

        try {
            $this->layananPersetujuan->setujuiPengiriman($pengiriman2, $env['pengelola']);
            $this->fail('Pengiriman kedua seharusnya ditolak karena sisa minyak hanya 20.000.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stok', $e->errors());
        }

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $pengiriman2->fresh()->status);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $pengiriman2->id)->count());
        $this->assertSame('800.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
        $this->assertSame('20.000', $this->layananStok->hitungStokTersedia($env['stokMinyak']));
    }

    public function test_persetujuan_pengiriman_langsung_membatasi_pembuatan_rencana_pengiriman_baru(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '500.000');

        $pengirimanDisetujui = $this->buatRencana('KRM-ANTI-301', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '350.000'],
        ]);
        $this->layananPersetujuan->setujuiPengiriman($pengirimanDisetujui, $env['pengelola']);

        $pelapor = User::factory()->create([
            'role' => Role::KepalaWilayah,
            'status' => StatusAkun::Aktif,
            'kode_wilayah' => '32.04.12',
        ]);

        $laporan = Laporan::create([
            'kode_laporan' => 'LAP-ANTI-301',
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => '32.04.12',
            'jenis' => 'KEBUTUHAN_PANGAN',
            'deskripsi' => 'Laporan kebutuhan lanjutan.',
            'urgensi' => 'TINGGI',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        $layananRencana = new LayananRencanaPengiriman($this->layananStok);

        try {
            $layananRencana->buatRencanaPengiriman(
                laporan: $laporan,
                gudangAsal: $env['gudang'],
                pembuat: $env['pengelola'],
                petugas: $env['petugas'],
                jadwalBerangkat: '2026-12-26 08:00:00',
                daftarDetail: [
                    ['komoditas_id' => $env['beras']->id, 'jumlah_dikirim' => '200.000'],
                ],
            );
            $this->fail('Pembuatan rencana pengiriman 200.000 seharusnya ditolak karena sisa stok tersedia 150.000.');
        } catch (ValidationException $e) {
            $pesan = implode(' ', $e->errors()['detail.0.jumlah_dikirim'] ?? []);
            $this->assertStringContainsString('150.000', $pesan);
            $this->assertStringContainsString('350.000', $pesan);
            $this->assertStringContainsString('dicadangkan', $pesan);
        }

        // Jumlah tepat sesuai sisa stok tersedia (150.000) harus diterima.
        $rencanaBaru = $layananRencana->buatRencanaPengiriman(
            laporan: $laporan,
            gudangAsal: $env['gudang'],
            pembuat: $env['pengelola'],
            petugas: $env['petugas'],
            jadwalBerangkat: '2026-12-26 08:00:00',
            daftarDetail: [
                ['komoditas_id' => $env['beras']->id, 'jumlah_dikirim' => '150.000'],
            ],
        );

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $rencanaBaru->status);
    }

    public function test_cadangan_aktif_dari_persetujuan_menggeser_rekomendasi_gudang_ke_gudang_pendukung(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '500.000');

        $gudangPendukung = Gudang::create([
            'kode_gudang' => 'GDG-ANTI-02',
            'nama' => 'Gudang Pendukung Dayeuhkolot',
            'instansi_id' => $env['instansi']->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Bojongsoang No. 12',
            'latitude' => -6.97,
            'longitude' => 107.64,
            'aktif' => true,
        ]);

        Stok::create([
            'gudang_id' => $gudangPendukung->id,
            'komoditas_id' => $env['beras']->id,
            'jumlah_fisik_layak' => '400.000',
            'mulai_pencatatan_lengkap' => now()->subDays(30)->toDateString(),
            'diperbarui_pada' => now(),
        ]);

        CakupanGudang::create([
            'gudang_id' => $env['gudang']->id,
            'kode_kecamatan' => '32.04.12',
            'is_utama' => true,
        ]);
        CakupanGudang::create([
            'gudang_id' => $gudangPendukung->id,
            'kode_kecamatan' => '32.04.12',
            'is_utama' => false,
        ]);

        $layananRekomendasi = new LayananRekomendasiGudang($this->layananStok);
        $kebutuhan = [$env['beras']->id => '300.000'];

        $sebelum = $layananRekomendasi->rekomendasikanGudang('32.04.12', $kebutuhan, $env['instansi']);
        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_CAKUPAN_UTAMA, $sebelum['status_rekomendasi']);
        $this->assertSame($env['gudang']->id, $sebelum['gudang_rekomendasi']['gudang_id']);

        // Setujui pengiriman 350 kg dari gudang utama sehingga stok tersedia tinggal 150 kg.
        $pengiriman = $this->buatRencana('KRM-ANTI-401', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '350.000'],
        ]);
        $this->layananPersetujuan->setujuiPengiriman($pengiriman, $env['pengelola']);

        $sesudah = $layananRekomendasi->rekomendasikanGudang('32.04.12', $kebutuhan, $env['instansi']);
        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_CAKUPAN_PENDUKUNG, $sesudah['status_rekomendasi']);
        $this->assertSame($gudangPendukung->id, $sesudah['gudang_rekomendasi']['gudang_id']);
        $this->assertTrue($sesudah['gudang_rekomendasi']['memenuhi_semua']);

        $kandidatUtama = $sesudah['daftar_kandidat']->firstWhere('gudang_id', $env['gudang']->id);
        $this->assertNotNull($kandidatUtama);
        $this->assertFalse($kandidatUtama['memenuhi_semua']);
        $this->assertSame(2, $kandidatUtama['peringkat']);
    }
}
