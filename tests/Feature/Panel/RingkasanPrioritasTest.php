<?php

namespace Tests\Feature\Panel;

use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\MutasiStok;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\LayananRingkasanPanel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PBI-30 / PSKE-146 · Ringkasan prioritas (stok kritis, laporan, pengiriman aktif)
 * di dashboard Superadmin, Badan Resmi, dan Kepala Wilayah.
 */
class RingkasanPrioritasTest extends TestCase
{
    use RefreshDatabase;

    private Instansi $instansiA;

    private Instansi $instansiB;

    private Gudang $gudangA;

    private Gudang $gudangB;

    private User $pencatat;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-08 12:00:00'));

        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat']);
        Wilayah::create(['kode' => '32.04', 'nama' => 'Kab. Bandung', 'kode_induk' => '32']);
        Wilayah::create(['kode' => '32.04.01', 'nama' => 'Soreang', 'kode_induk' => '32.04']);
        Wilayah::create(['kode' => '32.04.02', 'nama' => 'Banjaran', 'kode_induk' => '32.04']);

        $this->instansiA = $this->buatInstansi('Dinas Ketahanan Pangan');
        $this->instansiB = $this->buatInstansi('Perum Bulog');
        $this->gudangA = $this->buatGudang('Gudang Soreang', $this->instansiA, '32.04.01');
        $this->gudangB = $this->buatGudang('Gudang Banjaran', $this->instansiB, '32.04.02');
        $this->pencatat = User::factory()->badanResmi($this->instansiA->id)->create();

        $beras = Komoditas::create(['nama' => 'Beras', 'satuan' => 'kg']);
        $minyak = Komoditas::create(['nama' => 'Minyak goreng', 'satuan' => 'liter']);
        $gula = Komoditas::create(['nama' => 'Gula', 'satuan' => 'kg']);

        // Gudang A: beras habis (kritis), minyak tepat 30 hari (waspada), gula tanpa penyaluran (aman).
        $this->buatStok($this->gudangA, $beras, '0', '2026-12-08 09:15:00');
        $stokMinyak = $this->buatStok($this->gudangA, $minyak, '600', '2026-12-07 10:00:00');
        $this->buatPenyaluran($stokMinyak, '600');
        $this->buatStok($this->gudangA, $gula, '500', '2026-12-06 08:00:00');

        // Gudang instansi lain: beras habis, tidak boleh terhitung untuk instansi A.
        $this->buatStok($this->gudangB, $beras, '0', '2026-12-08 11:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function buatInstansi(string $nama): Instansi
    {
        return Instansi::create([
            'nama' => $nama,
            'alamat' => 'Jl. Contoh No. 1',
            'latitude' => -7.03,
            'longitude' => 107.51,
            'aktif' => true,
        ]);
    }

    private function buatGudang(string $nama, Instansi $instansi, string $kodeWilayah): Gudang
    {
        return Gudang::create([
            'nama' => $nama,
            'instansi_id' => $instansi->id,
            'kode_wilayah' => $kodeWilayah,
            'alamat' => 'Kawasan gudang',
            'latitude' => -7.03,
            'longitude' => 107.51,
            'aktif' => true,
        ]);
    }

    private function buatStok(Gudang $gudang, Komoditas $komoditas, string $fisik, string $diperbarui): Stok
    {
        return Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $komoditas->id,
            'jumlah_fisik_layak' => $fisik,
            'mulai_pencatatan_lengkap' => '2026-10-01',
            'diperbarui_pada' => $diperbarui,
        ]);
    }

    private function buatPenyaluran(Stok $stok, string $jumlah): void
    {
        DB::table('mutasi_stok')->insert([
            'stok_id' => $stok->id,
            'jenis' => MutasiStok::JENIS_PENYALURAN,
            'jumlah' => $jumlah,
            'saldo_setelah' => $stok->jumlah_fisik_layak,
            'waktu' => '2026-12-01 09:00:00',
            'ref_operasi' => 'UJI-'.(++$this->urut),
            'pencatat_id' => $this->pencatat->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function buatLaporan(User $pelapor, string $status, string $diubah): void
    {
        Carbon::setTestNow(Carbon::parse($diubah));
        Laporan::create([
            'kode_laporan' => 'LPR-UJI-'.(++$this->urut),
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => $pelapor->kode_wilayah,
            'jenis' => 'KEKURANGAN_STOK',
            'deskripsi' => 'Stok beras warga menipis.',
            'urgensi' => 'TINGGI',
            'status' => $status,
            'dibuat_pada' => now(),
        ]);
        Carbon::setTestNow(Carbon::parse('2026-12-08 12:00:00'));
    }

    private function buatPengiriman(Gudang $gudang, string $tujuan, string $status, string $diubah): void
    {
        Carbon::setTestNow(Carbon::parse($diubah));
        Pengiriman::create([
            'no_resi' => 'KRM-UJI-'.(++$this->urut),
            'gudang_asal_id' => $gudang->id,
            'kode_wilayah_tujuan' => $tujuan,
            'petugas_id' => $this->pencatat->id,
            'status' => $status,
        ]);
        Carbon::setTestNow(Carbon::parse('2026-12-08 12:00:00'));
    }

    /** Laporan dan pengiriman untuk dua wilayah dan dua instansi. */
    private function isiLaporanDanPengiriman(): array
    {
        $kwSoreang = User::factory()->kepalaWilayah('32.04.01')->create();
        $kwBanjaran = User::factory()->kepalaWilayah('32.04.02')->create();

        $this->buatLaporan($kwSoreang, Laporan::STATUS_DIAJUKAN, '2026-12-08 08:00:00');
        $this->buatLaporan($kwSoreang, Laporan::STATUS_DIVERIFIKASI, '2026-12-07 08:00:00');
        $this->buatLaporan($kwSoreang, Laporan::STATUS_DRAF, '2026-12-08 10:30:00');
        $this->buatLaporan($kwSoreang, Laporan::STATUS_SELESAI, '2026-12-01 08:00:00');
        $this->buatLaporan($kwBanjaran, Laporan::STATUS_DIAJUKAN, '2026-12-08 11:45:00');

        $this->buatPengiriman($this->gudangA, '32.04.01', Pengiriman::STATUS_DIKIRIM, '2026-12-08 07:20:00');
        $this->buatPengiriman($this->gudangA, '32.04.01', Pengiriman::STATUS_DISETUJUI, '2026-12-08 06:00:00');
        $this->buatPengiriman($this->gudangA, '32.04.01', Pengiriman::STATUS_SELESAI, '2026-12-05 06:00:00');
        $this->buatPengiriman($this->gudangA, '32.04.01', Pengiriman::STATUS_DIBATALKAN, '2026-12-04 06:00:00');
        $this->buatPengiriman($this->gudangB, '32.04.02', Pengiriman::STATUS_DIKIRIM, '2026-12-08 11:50:00');

        return [$kwSoreang, $kwBanjaran];
    }

    private function ringkasan(User $user): array
    {
        return app(LayananRingkasanPanel::class)->untuk($user);
    }

    public function test_badan_resmi_hanya_menghitung_gudang_instansinya(): void
    {
        $this->isiLaporanDanPengiriman();
        $hasil = $this->ringkasan(User::factory()->badanResmi($this->instansiA->id)->create());

        $this->assertSame(1, $hasil['stok']['kritis']);
        $this->assertSame(1, $hasil['stok']['waspada']);
        $this->assertSame(3, $hasil['stok']['total']);
        $this->assertSame('2026-12-08 09:15', $hasil['stok']['diperbarui']->format('Y-m-d H:i'));

        // Pengiriman dari gudang instansi A saja: 1 dikirim + 1 disetujui.
        $this->assertSame(2, $hasil['pengiriman']['jumlah']);
        $this->assertSame(1, $hasil['pengiriman']['dalam_perjalanan']);
        $this->assertSame('2026-12-08 07:20', $hasil['pengiriman']['diperbarui']->format('Y-m-d H:i'));

        // Laporan menunggu verifikasi mengikuti cakupan laporan Badan Resmi.
        $this->assertSame(2, $hasil['laporan']['jumlah']);
    }

    public function test_superadmin_menghitung_seluruh_data(): void
    {
        $this->isiLaporanDanPengiriman();
        $hasil = $this->ringkasan(User::factory()->superadmin()->create());

        $this->assertSame(2, $hasil['stok']['kritis']);
        $this->assertSame(4, $hasil['stok']['total']);
        $this->assertSame('2026-12-08 11:00', $hasil['stok']['diperbarui']->format('Y-m-d H:i'));
        $this->assertSame(2, $hasil['laporan']['jumlah']);
        $this->assertSame('2026-12-08 11:45', $hasil['laporan']['diperbarui']->format('Y-m-d H:i'));
        $this->assertSame(3, $hasil['pengiriman']['jumlah']);
        $this->assertSame(2, $hasil['pengiriman']['dalam_perjalanan']);
    }

    public function test_kepala_wilayah_melihat_status_per_komoditas_dan_data_wilayahnya(): void
    {
        [$kwSoreang, $kwBanjaran] = $this->isiLaporanDanPengiriman();

        $soreang = $this->ringkasan($kwSoreang);
        $this->assertSame(1, $soreang['stok']['kritis']);
        $this->assertSame(1, $soreang['stok']['waspada']);
        $this->assertSame(3, $soreang['stok']['total']);
        $this->assertSame(2, $soreang['laporan']['jumlah']);
        $this->assertSame(1, $soreang['laporan']['draf']);
        $this->assertSame('2026-12-08 10:30', $soreang['laporan']['diperbarui']->format('Y-m-d H:i'));
        $this->assertSame(2, $soreang['pengiriman']['jumlah']);

        $banjaran = $this->ringkasan($kwBanjaran);
        $this->assertSame(1, $banjaran['stok']['kritis']);
        $this->assertSame(1, $banjaran['stok']['total']);
        $this->assertSame(1, $banjaran['laporan']['jumlah']);
        $this->assertSame(1, $banjaran['pengiriman']['jumlah']);
    }

    public function test_akun_tanpa_cakupan_mendapat_nol_dan_tanpa_waktu(): void
    {
        $this->isiLaporanDanPengiriman();
        $hasil = $this->ringkasan(User::factory()->kepalaWilayah('32.73')->create());

        $this->assertSame(['kritis' => 0, 'waspada' => 0, 'total' => 0, 'diperbarui' => null], $hasil['stok']);
        $this->assertSame(0, $hasil['laporan']['jumlah']);
        $this->assertNull($hasil['laporan']['diperbarui']);
        $this->assertSame(0, $hasil['pengiriman']['jumlah']);
        $this->assertNull($hasil['pengiriman']['diperbarui']);
    }

    public function test_dashboard_badan_resmi_menampilkan_angka_dan_waktu_pembaruan(): void
    {
        $this->isiLaporanDanPengiriman();
        $pengelola = User::factory()->badanResmi($this->instansiA->id)->create();

        $this->actingAs($pengelola)->get('/panel/instansi')
            ->assertOk()
            ->assertSee('Prioritas hari ini')
            ->assertSeeInOrder(['Stok kritis', '1', '1 waspada dari 3 pasangan gudang dan komoditas.'])
            ->assertSee('datetime="2026-12-08T09:15:00+07:00"', false)
            ->assertSeeInOrder(['Pengiriman aktif', '2', '1 sedang dalam perjalanan.'])
            ->assertSee(route('panel.instansi.stok.index'), false)
            ->assertSee(route('panel.instansi.pengiriman.index'), false)
            ->assertDontSee('Layar M-12');
    }

    public function test_dashboard_kepala_wilayah_menampilkan_ringkasan_wilayah(): void
    {
        [$kwSoreang] = $this->isiLaporanDanPengiriman();

        $this->actingAs($kwSoreang)->get('/panel/wilayah')
            ->assertOk()
            ->assertSee('Prioritas hari ini')
            ->assertSeeInOrder(['Komoditas kritis', '1 waspada dari 3 komoditas di wilayah Anda.'])
            ->assertSeeInOrder(['Laporan sedang diproses', '2', '1 draf belum diajukan.'])
            ->assertSee('datetime="2026-12-08T10:30:00+07:00"', false)
            ->assertSee('Pengiriman menuju wilayah');
    }

    public function test_dashboard_superadmin_menampilkan_ringkasan_dan_belum_ada_data(): void
    {
        // Tanpa laporan dan pengiriman: kartu tetap tampil dengan keterangan belum ada data.
        $this->actingAs(User::factory()->superadmin()->create())->get('/admin')
            ->assertOk()
            ->assertSee('Prioritas hari ini')
            ->assertSee('Laporan menunggu verifikasi')
            ->assertSee('Tidak ada antrean')
            ->assertSee('Belum ada data');
    }
}
