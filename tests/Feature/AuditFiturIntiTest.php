<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Artikel;
use App\Models\CakupanGudang;
use App\Models\DetailPengiriman;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\MutasiStok;
use App\Models\Notifikasi;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\LayananPengiriman;
use App\Services\LayananPersetujuanPengiriman;
use App\Services\LayananStok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PSKE-167 · Regresi temuan audit fitur inti: stok, peta, laporan, penerimaan, akun, dan artikel.
 */
class AuditFiturIntiTest extends TestCase
{
    use RefreshDatabase;

    private Instansi $instansi;

    private Gudang $gudang;

    private Komoditas $beras;

    private Komoditas $minyak;

    private User $pengelola;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        app()->setLocale('id');

        foreach ([['32', 'Jawa Barat', null], ['32.04', 'Kab. Bandung', '32'], ['32.04.12', 'Dayeuhkolot', '32.04']] as [$kode, $nama, $induk]) {
            Wilayah::create(['kode' => $kode, 'nama' => $nama, 'kode_induk' => $induk, 'jumlah_penduduk' => 1000]);
        }
        Wilayah::create(['kode' => '32.04.12.2001', 'nama' => 'Citeureup', 'kode_induk' => '32.04.12', 'jumlah_penduduk' => 100])
            ->forceFill(['lat' => '-6.9800000', 'lng' => '107.6200000'])
            ->save();

        $this->instansi = Instansi::create(['nama' => 'Bulog', 'alamat' => 'Bandung', 'latitude' => '-7', 'longitude' => '107', 'aktif' => true]);
        $this->gudang = Gudang::create([
            'nama' => 'Gudang Dayeuhkolot', 'instansi_id' => $this->instansi->id, 'kode_wilayah' => '32.04.12',
            'alamat' => 'Dayeuhkolot', 'latitude' => '-7', 'longitude' => '107', 'aktif' => true,
        ]);
        CakupanGudang::create(['gudang_id' => $this->gudang->id, 'kode_kecamatan' => '32.04.12', 'is_utama' => true]);
        $this->beras = Komoditas::create(['nama' => 'Beras', 'satuan' => 'kg', 'kebutuhan_per_kapita_harian' => 0.25]);
        $this->minyak = Komoditas::create(['nama' => 'Minyak Goreng', 'satuan' => 'liter', 'kebutuhan_per_kapita_harian' => 0.05]);
        $this->pengelola = User::factory()->pengelola($this->instansi->id)->create();
    }

    private function buatStok(Komoditas $komoditas, int $fisik, int $penyaluran = 0): Stok
    {
        $stok = Stok::create([
            'gudang_id' => $this->gudang->id, 'komoditas_id' => $komoditas->id, 'jumlah_fisik_layak' => $fisik,
            'mulai_pencatatan_lengkap' => today()->subDays(40), 'diperbarui_pada' => now(),
        ]);
        if ($penyaluran > 0) {
            MutasiStok::create([
                'stok_id' => $stok->id, 'jenis' => MutasiStok::JENIS_PENYALURAN, 'jumlah' => $penyaluran, 'saldo_setelah' => $fisik,
                'waktu' => today()->subDay()->format('Y-m-d H:i:s.000'), 'ref_operasi' => 'UJI-'.$stok->id, 'pencatat_id' => $this->pengelola->id,
            ]);
        }

        return $stok;
    }

    private function buatPengiriman(int $jumlah, string $status = Pengiriman::STATUS_DIRENCANAKAN): Pengiriman
    {
        $pengiriman = Pengiriman::create([
            'no_resi' => 'KP-UJI-'.$jumlah, 'gudang_asal_id' => $this->gudang->id, 'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $this->pengelola->id, 'petugas_id' => $this->pengelola->id, 'status' => $status, 'jadwal_berangkat' => now(),
        ]);
        DetailPengiriman::create(['pengiriman_id' => $pengiriman->id, 'komoditas_id' => $this->beras->id, 'jumlah_dikirim' => $jumlah]);

        return $pengiriman;
    }

    private function kepalaWilayah(): User
    {
        return User::factory()->create(['role' => Role::KepalaWilayah, 'status' => StatusAkun::Aktif, 'kode_wilayah' => '32.04.12']);
    }

    private function berangkatkan(Pengiriman $pengiriman): void
    {
        app(LayananPersetujuanPengiriman::class)->setujuiPengiriman($pengiriman, $this->pengelola);
        app(LayananPengiriman::class)->berangkatkan($pengiriman->fresh(), $this->pengelola);
    }

    public function test_keberangkatan_tidak_memicu_peringatan_kritis_palsu(): void
    {
        $this->buatStok($this->beras, 4500, 3100);

        $this->berangkatkan($this->buatPengiriman(1500));

        $this->assertSame(0, Notifikasi::where('jenis', Notifikasi::JENIS_STOK_KRITIS)->count());
    }

    public function test_popup_desa_memisahkan_kg_dan_liter(): void
    {
        $this->buatStok($this->beras, 4500);
        $this->buatStok($this->minyak, 1800);

        $desa = $this->getJson('/api/peta/desa?kode_kecamatan=32.04.12')->assertOk()->json('desa.0');

        $this->assertEquals(4500, $desa['indikator_stok']['stok_kg']);
        $this->assertEquals(
            ['kg' => 4500, 'liter' => 1800],
            array_column($desa['indikator_stok']['rekap_satuan'], 'stok_tersedia', 'satuan'),
        );
        $this->assertEquals(
            ['kg' => 25, 'liter' => 5],
            array_column($desa['indikator_kebutuhan']['rekap_kebutuhan'], 'kebutuhan_harian', 'satuan'),
        );
    }

    public function test_aktivitas_gudang_menampilkan_jenis_dan_pecahan_yang_benar(): void
    {
        $stok = $this->buatStok($this->beras, 100);
        app(LayananStok::class)->sesuaikanSaldo($stok, '150.4', $this->pengelola);

        $aktivitas = $this->getJson('/api/peta?level=3&kode_induk=32.04')->assertOk()->json('wilayah.0.aktivitas.0');

        $this->assertSame('penyesuaian', $aktivitas['jenis']);
        $this->assertSame('Penyesuaian 50,4 kg Beras', $aktivitas['judul']);
    }

    public function test_pesan_salah_isi_laporan_muncul_di_baris_yang_benar(): void
    {
        $this->actingAs($this->kepalaWilayah())
            ->post(route('panel.wilayah.laporan.store'), [
                'jenis' => array_key_first(Laporan::PILIHAN_JENIS),
                'urgensi' => array_key_first(Laporan::PILIHAN_URGENSI),
                'aksi' => 'draf',
                'detail' => [
                    ['komoditas_id' => '', 'jumlah_dibutuhkan' => '', 'stok_dilaporkan' => ''],
                    ['komoditas_id' => $this->beras->id, 'jumlah_dibutuhkan' => 'seribu', 'stok_dilaporkan' => ''],
                ],
            ])
            ->assertSessionHasErrors(['detail.1.jumlah_dibutuhkan' => 'Jumlah dibutuhkan harus berupa angka, misalnya 1000 atau 12,5.'])
            ->assertSessionDoesntHaveErrors('detail.0.jumlah_dibutuhkan');
        $this->assertCount(1, session('errors')->get('detail.1.jumlah_dibutuhkan'));
    }

    public function test_akun_yang_baru_diaktifkan_tidak_ikut_terkunci(): void
    {
        $akun = User::factory()->create(['email' => 'baru@contoh.test', 'password' => 'RahasiaUji123', 'status' => StatusAkun::Menunggu]);
        for ($i = 0; $i < 6; $i++) {
            $this->post('/login', ['email' => $akun->email, 'password' => 'RahasiaUji123'])->assertSessionHasErrors('email');
        }
        $akun->forceFill(['status' => StatusAkun::Aktif])->save();

        $this->post('/login', ['email' => $akun->email, 'password' => 'RahasiaUji123']);

        $this->assertAuthenticatedAs($akun);
    }

    public function test_alasan_penolakan_akun_dibatasi_sesuai_kolom_database(): void
    {
        $superadmin = User::factory()->create(['role' => Role::Superadmin, 'status' => StatusAkun::Aktif]);
        $pendaftar = User::factory()->create(['status' => StatusAkun::Menunggu]);

        $this->actingAs($superadmin)
            ->post(route('admin.akun.tolak', $pendaftar), ['alasan_penolakan' => str_repeat('a', 256)])
            ->assertSessionHasErrors(['alasan_penolakan' => 'Alasan penolakan maksimal 255 karakter.']);
    }

    public function test_hasil_penerimaan_tampil_di_halaman_pengiriman(): void
    {
        $pengiriman = $this->buatPengiriman(600, Pengiriman::STATUS_SELESAI);
        $penerimaan = DB::table('penerimaan')->insertGetId([
            'pengiriman_id' => $pengiriman->id, 'pencatat_id' => $this->pengelola->id, 'ref_operasi' => 'UJI-TERIMA', 'waktu_diterima' => now(),
        ]);
        DB::table('detail_penerimaan')->insert([
            'penerimaan_id' => $penerimaan, 'komoditas_id' => $this->beras->id,
            'jumlah_dikirim' => 600, 'jumlah_diterima' => 555, 'alasan_selisih' => 'Rusak saat pengiriman',
        ]);

        $this->actingAs($this->pengelola)
            ->get(route('panel.instansi.pengiriman.show', $pengiriman))
            ->assertOk()
            ->assertSee('Diterima 555 kg')
            ->assertSee('Rusak saat pengiriman');
    }

    public function test_subjudul_dan_poin_artikel_tampil_tanpa_membuka_celah_html(): void
    {
        $artikel = Artikel::create([
            'judul' => 'Simpan beras', 'isi' => "## Langkah\n\n- Wadah kering\n- Tutup rapat\n\n<script>alert(1)</script> [klik](javascript:alert(1))",
            'terbit' => true, 'diterbitkan_pada' => now(), 'penulis_id' => $this->pengelola->id,
        ]);

        $isi = $this->get(route('artikel.show', $artikel))->assertOk()->getContent();

        $this->assertStringContainsString('<h2>Langkah</h2>', $isi);
        $this->assertStringContainsString('<li>Wadah kering</li>', $isi);
        $this->assertStringNotContainsString('<script>alert(1)', $isi);
        $this->assertStringNotContainsString('href="javascript:', $isi);
    }

    public function test_centang_terbit_tetap_mati_setelah_validasi_gagal(): void
    {
        $artikel = Artikel::create(['judul' => 'A', 'isi' => 'B', 'terbit' => true, 'diterbitkan_pada' => now(), 'penulis_id' => $this->pengelola->id]);
        $ubah = route('panel.instansi.artikel.edit', $artikel);

        $this->actingAs($this->pengelola)->from($ubah)
            ->put(route('panel.instansi.artikel.update', $artikel), ['judul' => '', 'isi' => 'B', 'terbit' => '0'])
            ->assertSessionHasErrors(['judul' => 'Judul wajib diisi.']);

        $this->assertDoesNotMatchRegularExpression('/type="checkbox" name="terbit" value="1"\s+checked/', $this->get($ubah)->getContent());
    }

    private function laporanTerverifikasi(int $beras): Laporan
    {
        $laporan = Laporan::create([
            'kode_laporan' => 'LPR-UJI-1', 'pelapor_id' => $this->kepalaWilayah()->id, 'kode_wilayah' => '32.04.12',
            'jenis' => 'KEBUTUHAN_PANGAN', 'urgensi' => 'TINGGI', 'deskripsi' => 'Uji', 'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(), 'diverifikasi_pada' => now(),
        ]);
        DB::table('detail_laporan')->insert(['laporan_id' => $laporan->id, 'komoditas_id' => $this->beras->id, 'jumlah_dibutuhkan' => $beras]);

        return $laporan;
    }

    public function test_gudang_kosong_tidak_direkomendasikan_saat_ada_gudang_berisi(): void
    {
        $this->buatStok($this->beras, 0);
        $berisi = Gudang::create([
            'nama' => 'Gudang Pendukung', 'instansi_id' => $this->instansi->id, 'kode_wilayah' => '32.04.12',
            'alamat' => 'Dayeuhkolot', 'latitude' => '-7', 'longitude' => '107', 'aktif' => true,
        ]);
        CakupanGudang::create(['gudang_id' => $berisi->id, 'kode_kecamatan' => '32.04.12', 'is_utama' => false]);
        Stok::create(['gudang_id' => $berisi->id, 'komoditas_id' => $this->beras->id, 'jumlah_fisik_layak' => 450]);

        $this->actingAs($this->pengelola)
            ->getJson(route('panel.instansi.pengiriman.rekomendasi', $this->laporanTerverifikasi(500)))
            ->assertOk()
            ->assertJsonPath('gudang_rekomendasi.gudang_id', $berisi->id);
    }

    public function test_nomor_baris_rencana_dirapikan_setelah_validasi_gagal(): void
    {
        $laporan = $this->laporanTerverifikasi(100);
        $buat = route('panel.instansi.pengiriman.create');

        $isi = $this->actingAs($this->pengelola)->from($buat)->followingRedirects()
            ->post(route('panel.instansi.pengiriman.store'), [
                'laporan_id' => $laporan->id, 'gudang_asal_id' => $this->gudang->id, 'petugas_id' => $this->pengelola->id, 'jadwal_berangkat' => '',
                'detail' => [
                    1 => ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '50'],
                    2 => ['komoditas_id' => $this->minyak->id, 'jumlah_dikirim' => 'sepuluh'],
                ],
            ])->assertOk()->getContent();

        $this->assertSame(1, substr_count($isi, 'name="detail[0][jumlah_dikirim]"'));
        $this->assertSame(1, substr_count($isi, 'name="detail[1][jumlah_dikirim]"'));
        $this->assertSame(0, substr_count($isi, 'name="detail[2][jumlah_dikirim]"'));
        $this->assertSame(1, substr_count($isi, 'alert alert-error'));
    }
}
