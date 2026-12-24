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
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\LayananPembatalanPengiriman;
use App\Services\LayananPengiriman;
use App\Services\LayananPersetujuanPengiriman;
use App\Services\LayananRekomendasiGudang;
use App\Services\LayananStok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PelepasanCadanganPembatalanTest extends TestCase
{
    use RefreshDatabase;

    private LayananStok $layananStok;

    private LayananPersetujuanPengiriman $layananPersetujuan;

    private LayananPembatalanPengiriman $layananPembatalan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->layananStok = new LayananStok;
        $this->layananPersetujuan = new LayananPersetujuanPengiriman($this->layananStok);
        $this->layananPembatalan = new LayananPembatalanPengiriman;
    }

    /**
     * @return array{
     *     instansi: Instansi,
     *     gudang: Gudang,
     *     beras: Komoditas,
     *     minyak: Komoditas,
     *     gula: Komoditas,
     *     stokBeras: Stok,
     *     stokMinyak: Stok,
     *     stokGula: Stok,
     *     pengelola: User,
     *     petugas: User
     * }
     */
    private function siapkanLingkungan(
        string $fisikBeras = '500.000',
        string $fisikMinyak = '200.000',
        string $fisikGula = '150.000',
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
            'kode_gudang' => 'GDG-LEPAS-01',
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
        $gula = Komoditas::create(['nama' => 'Gula Pasir', 'satuan' => 'kg']);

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

        $stokGula = Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $gula->id,
            'jumlah_fisik_layak' => $fisikGula,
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
            'gula',
            'stokBeras',
            'stokMinyak',
            'stokGula',
            'pengelola',
            'petugas',
        );
    }

    /**
     * @param  list<array{komoditas: Komoditas, jumlah: string}>  $items
     */
    private function buatDanSetujui(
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

        return $this->layananPersetujuan->setujuiPengiriman($pengiriman, $pengelola);
    }

    public function test_pembatalan_pengiriman_satu_hanya_melepas_cadangan_sendiri_dan_menjaga_cadangan_pengiriman_dua(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '500.000');

        $p1 = $this->buatDanSetujui('KRM-LPS-01', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '200.000'],
        ]);
        $p2 = $this->buatDanSetujui('KRM-LPS-02', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '180.000'],
        ]);

        $this->assertSame('380.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
        $this->assertSame('120.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        $this->layananPembatalan->batalkanPengiriman($p1, $env['pengelola'], 'Perubahan rute distribusi');

        $this->assertDatabaseHas('cadangan', [
            'pengiriman_id' => $p1->id,
            'status' => Cadangan::STATUS_BATAL,
        ]);
        $this->assertDatabaseHas('cadangan', [
            'pengiriman_id' => $p2->id,
            'status' => Cadangan::STATUS_AKTIF,
        ]);

        // Hanya jatah p1 (200) yang dilepas; jatah p2 (180) tetap terkunci aktif.
        $this->assertSame('180.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
        $this->assertSame('320.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $p2->fresh()->status);
    }

    public function test_pembatalan_tiga_komoditas_melepas_semua_cadangan_dengan_waktu_seragam_dan_memulihkan_semua_stok(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '500.000', fisikMinyak: '200.000', fisikGula: '150.000');

        $pengiriman = $this->buatDanSetujui('KRM-LPS-MULTI', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '250.500'],
            ['komoditas' => $env['minyak'], 'jumlah' => '75.250'],
            ['komoditas' => $env['gula'], 'jumlah' => '40.125'],
        ]);

        $this->assertSame('249.500', $this->layananStok->hitungStokTersedia($env['stokBeras']));
        $this->assertSame('124.750', $this->layananStok->hitungStokTersedia($env['stokMinyak']));
        $this->assertSame('109.875', $this->layananStok->hitungStokTersedia($env['stokGula']));

        $waktuBatal = Carbon::parse('2026-12-24 17:15:30');
        $this->layananPembatalan->batalkanPengiriman($pengiriman, $env['pengelola'], 'Pembatalan pengiriman paket lengkap', $waktuBatal);

        $semuaBatal = Cadangan::where('pengiriman_id', $pengiriman->id)->batal()->get();
        $this->assertCount(3, $semuaBatal);
        foreach ($semuaBatal as $baris) {
            $this->assertSame(Cadangan::STATUS_BATAL, $baris->status);
            $this->assertTrue($baris->selesai_pada->equalTo($waktuBatal));
        }

        $this->assertSame('500.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
        $this->assertSame('200.000', $this->layananStok->hitungStokTersedia($env['stokMinyak']));
        $this->assertSame('150.000', $this->layananStok->hitungStokTersedia($env['stokGula']));
    }

    public function test_siklus_batal_lalu_setujui_dan_berangkatkan_pengiriman_pengganti_tanpa_sisa_cadangan_aktif(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '400.000');

        $pAwal = $this->buatDanSetujui('KRM-AWAL-01', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '350.000'],
        ]);

        // Batalkan pengiriman awal -> stok tersedia kembali 400.000.
        $this->layananPembatalan->batalkanPengiriman($pAwal, $env['pengelola'], 'Diganti armada berkapasitas besar');

        // Setujui dan berangkatkan pengiriman pengganti sebesar 380.000.
        $pPengganti = $this->buatDanSetujui('KRM-GANTI-01', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '380.000'],
        ]);

        $layananPengiriman = new LayananPengiriman($this->layananStok);
        $layananPengiriman->berangkatkan($pPengganti, $env['petugas'], 'Dermaga Gudang');

        $this->assertSame(Pengiriman::STATUS_DIBATALKAN, $pAwal->fresh()->status);
        $this->assertSame(Pengiriman::STATUS_DIKIRIM, $pPengganti->fresh()->status);
        $this->assertDatabaseHas('cadangan', ['pengiriman_id' => $pAwal->id, 'status' => Cadangan::STATUS_BATAL]);
        $this->assertDatabaseHas('cadangan', ['pengiriman_id' => $pPengganti->id, 'status' => Cadangan::STATUS_SELESAI]);
        $this->assertSame('0.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
        $this->assertSame('20.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame('20.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
    }

    public function test_pembatalan_pengiriman_memulihkan_rekomendasi_kembali_ke_gudang_utama(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '500.000');

        $gudangPendukung = Gudang::create([
            'kode_gudang' => 'GDG-LEPAS-02',
            'nama' => 'Gudang Pendukung Dayeuhkolot',
            'instansi_id' => $env['instansi']->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Bojongsoang No. 99',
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

        // Setujui pengiriman 400 kg di gudang utama -> rekomendasi bergeser ke gudang pendukung.
        $pengiriman = $this->buatDanSetujui('KRM-REK-BATAL', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '400.000'],
        ]);

        $layananRekomendasi = new LayananRekomendasiGudang($this->layananStok);
        $kebutuhan = [$env['beras']->id => '300.000'];

        $saatTercadang = $layananRekomendasi->rekomendasikanGudang('32.04.12', $kebutuhan, $env['instansi']);
        $this->assertSame($gudangPendukung->id, $saatTercadang['gudang_rekomendasi']['gudang_id']);
        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_CAKUPAN_PENDUKUNG, $saatTercadang['status_rekomendasi']);

        // Batalkan pengiriman di gudang utama -> rekomendasi langsung kembali ke gudang utama.
        $this->layananPembatalan->batalkanPengiriman($pengiriman, $env['pengelola'], 'Batal kirim dari gudang utama');

        $setelahBatal = $layananRekomendasi->rekomendasikanGudang('32.04.12', $kebutuhan, $env['instansi']);
        $this->assertSame($env['gudang']->id, $setelahBatal['gudang_rekomendasi']['gudang_id']);
        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_CAKUPAN_UTAMA, $setelahBatal['status_rekomendasi']);
        $this->assertTrue($setelahBatal['gudang_rekomendasi']['memenuhi_semua']);
    }

    public function test_pembatalan_setelah_mutasi_keluar_lain_hanya_memulihkan_sesuai_saldo_fisik_aktual(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '500.000');

        $pengiriman = $this->buatDanSetujui('KRM-MIX-01', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '300.000'],
        ]);

        // Pakai sebagian stok tersedia (150 dari 200) untuk penyaluran & barang rusak.
        $this->layananStok->catatPenyaluran($env['stokBeras'], '120.000', $env['pengelola'], 'REF-MIX-SALUR');
        $this->layananStok->catatRusak($env['stokBeras'], '30.000', $env['pengelola'], 'REF-MIX-RUSAK');

        $ringkasSebelum = $this->layananStok->ringkasKetersediaanStok($env['stokBeras']);
        $this->assertSame('350.000', $ringkasSebelum['fisik']);
        $this->assertSame('300.000', $ringkasSebelum['cadangan_aktif']);
        $this->assertSame('50.000', $ringkasSebelum['tersedia']);

        // Batalkan pengiriman -> tersedia pulih tepat ke saldo fisik aktual (350.000), bukan saldo awal (500.000).
        $this->layananPembatalan->batalkanPengiriman($pengiriman, $env['pengelola'], 'Pengiriman dibatalkan');

        $ringkasSesudah = $this->layananStok->ringkasKetersediaanStok($env['stokBeras']);
        $this->assertSame('350.000', $ringkasSesudah['fisik']);
        $this->assertSame('0.000', $ringkasSesudah['cadangan_aktif']);
        $this->assertSame('350.000', $ringkasSesudah['tersedia']);
    }

    public function test_pembatalan_ditolak_jika_pengiriman_atau_pembatal_tidak_ditemukan_atau_berstatus_menunggu_ditolak(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '300.000');

        try {
            $this->layananPembatalan->batalkanPengiriman(888888, $env['pengelola'], 'Pengiriman tidak ada');
            $this->fail('Pembatalan pengiriman_id tidak ditemukan seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pengiriman_id', $e->errors());
        }

        $pengiriman = $this->buatDanSetujui('KRM-FAIL-01', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '100.000'],
        ]);

        $pengelolaMenunggu = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PENGELOLA,
            'status' => StatusAkun::Menunggu,
            'instansi_id' => $env['instansi']->id,
        ]);

        $pengelolaDitolak = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PENGELOLA,
            'status' => StatusAkun::Ditolak,
            'instansi_id' => $env['instansi']->id,
        ]);

        foreach ([999999, $pengelolaMenunggu, $pengelolaDitolak] as $pembatalInvalid) {
            try {
                $this->layananPembatalan->batalkanPengiriman($pengiriman, $pembatalInvalid, 'Alasan valid');
                $this->fail('Pembatal tidak valid seharusnya ditolak.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('pembatal_id', $e->errors());
            }
        }

        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $pengiriman->fresh()->status);
        $this->assertSame(1, Cadangan::where('pengiriman_id', $pengiriman->id)->aktif()->count());
    }

    public function test_pengiriman_dibatalkan_tidak_dapat_disetujui_ulang_maupun_diberangkatkan(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '300.000');

        $pengiriman = $this->buatDanSetujui('KRM-TERMINAL-01', $env['gudang'], $env['pengelola'], $env['petugas'], [
            ['komoditas' => $env['beras'], 'jumlah' => '100.000'],
        ]);

        $this->layananPembatalan->batalkanPengiriman($pengiriman, $env['pengelola'], 'Status terminal dibatalkan');

        try {
            $this->layananPersetujuan->setujuiPengiriman($pengiriman->fresh(), $env['pengelola']);
            $this->fail('Pengiriman berstatus DIBATALKAN tidak boleh disetujui kembali.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $layananPengiriman = new LayananPengiriman($this->layananStok);

        try {
            $layananPengiriman->berangkatkan($pengiriman->fresh(), $env['petugas'], 'Gerbang Gudang');
            $this->fail('Pengiriman berstatus DIBATALKAN tidak boleh diberangkatkan.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertSame(Pengiriman::STATUS_DIBATALKAN, $pengiriman->fresh()->status);
        $this->assertSame('300.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame('0.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
    }
}
