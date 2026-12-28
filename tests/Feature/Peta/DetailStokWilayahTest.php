<?php

namespace Tests\Feature\Peta;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\CakupanGudang;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\MutasiStok;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use Database\Seeders\DataSimulasiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Pengujian PBI-16 · Detail stok wilayah pada layar M-03 (PSKE-73).
 *
 * Mencakup:
 * - PSKE-74: Rekap per komoditas dari gudang unik; satuan berbeda tidak dijumlahkan.
 * - PSKE-75: Kelengkapan ditampilkan, misalnya "8 dari 10 gudang lengkap".
 * - PSKE-76: Skenario kebutuhan teoretis tampil terpisah dan diberi label.
 */
class DetailStokWilayahTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_pske_74_rekap_komoditas_gudang_unik_dan_satuan_berbeda_tidak_dijumlahkan(): void
    {
        $hariIni = Carbon::today();
        [$instansi, $pencatat] = $this->buatInstansiDanPencatat();

        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat', 'kode_induk' => null, 'jumlah_penduduk' => 1000000]);
        Wilayah::create(['kode' => '32.04', 'nama' => 'Kab. Bandung', 'kode_induk' => '32', 'jumlah_penduduk' => 500000]);
        Wilayah::create(['kode' => '32.04.12', 'nama' => 'Dayeuhkolot', 'kode_induk' => '32.04', 'jumlah_penduduk' => 100000]);
        Wilayah::create(['kode' => '32.04.13', 'nama' => 'Bojongsoang', 'kode_induk' => '32.04', 'jumlah_penduduk' => 100000]);
        Wilayah::create(['kode' => '32.73', 'nama' => 'Kota Bandung', 'kode_induk' => '32', 'jumlah_penduduk' => 400000]);
        Wilayah::create(['kode' => '32.73.01', 'nama' => 'Sukasari', 'kode_induk' => '32.73', 'jumlah_penduduk' => 80000]);

        $gudangA = Gudang::create([
            'kode_gudang' => 'GDG-A',
            'nama' => 'Gudang A Multi-Kecamatan',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Dayeuhkolot',
            'latitude' => '-6.9881000',
            'longitude' => '107.6263000',
            'aktif' => true,
        ]);
        $gudangB = Gudang::create([
            'kode_gudang' => 'GDG-B',
            'nama' => 'Gudang B Bojongsoang',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.13',
            'alamat' => 'Jl. Bojongsoang',
            'latitude' => '-6.9814000',
            'longitude' => '107.6542000',
            'aktif' => true,
        ]);
        $gudangLiter = Gudang::create([
            'kode_gudang' => 'GDG-LTR',
            'nama' => 'Gudang Khusus Minyak',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.73.01',
            'alamat' => 'Jl. Sukasari',
            'latitude' => '-6.8722000',
            'longitude' => '107.5855000',
            'aktif' => true,
        ]);

        // Gudang A mencakup dua kecamatan sekaligus — pada level kabupaten harus dihitung 1 kali.
        CakupanGudang::create(['gudang_id' => $gudangA->id, 'kode_kecamatan' => '32.04.12', 'is_utama' => true]);
        CakupanGudang::create(['gudang_id' => $gudangA->id, 'kode_kecamatan' => '32.04.13', 'is_utama' => false]);
        CakupanGudang::create(['gudang_id' => $gudangB->id, 'kode_kecamatan' => '32.04.13', 'is_utama' => true]);
        CakupanGudang::create(['gudang_id' => $gudangLiter->id, 'kode_kecamatan' => '32.73.01', 'is_utama' => true]);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);
        $gula = Komoditas::create(['nama' => 'Gula Pasir', 'satuan' => 'kg']);
        $minyak = Komoditas::create(['nama' => 'Minyak Goreng', 'satuan' => 'liter']);

        $this->buatStokDenganPenyaluran($gudangA, $beras, $pencatat, stokKg: 1000, penyaluran30Hari: 600, umurHari: 40, acuan: $hariIni, refPrefix: 'A-BRS');
        $this->buatStokDenganPenyaluran($gudangA, $minyak, $pencatat, stokKg: 500, penyaluran30Hari: 150, umurHari: 40, acuan: $hariIni, refPrefix: 'A-MYK');
        $this->buatStokDenganPenyaluran($gudangB, $gula, $pencatat, stokKg: 300, penyaluran30Hari: 300, umurHari: 40, acuan: $hariIni, refPrefix: 'B-GLA');
        $this->buatStokDenganPenyaluran($gudangLiter, $minyak, $pencatat, stokKg: 420, penyaluran30Hari: 210, umurHari: 40, acuan: $hariIni, refPrefix: 'L-MYK');

        $res = $this->getJson('/api/peta?level=2&kode_induk=32');
        $res->assertOk();

        $byKode = collect($res->json('wilayah'))->keyBy('kode_wilayah');
        $kabBandung = $byKode['32.04'];

        // Gudang unik = 2 (Gudang A + Gudang B), tidak dobel walau Gudang A melayani 2 kecamatan.
        $this->assertSame(2, $kabBandung['jumlah_gudang']);

        // Penggunaan harian per komoditas tampil akurat (600/30 = 20, 300/30 = 10, 150/30 = 5).
        $komoditasMap = collect($kabBandung['komoditas'])->keyBy('nama');
        $this->assertEqualsWithDelta(1000.0, $komoditasMap['Beras Medium']['jumlah'], 0.01);
        $this->assertEqualsWithDelta(20.0, $komoditasMap['Beras Medium']['penggunaan_harian'], 0.01);
        $this->assertEqualsWithDelta(50.0, $komoditasMap['Beras Medium']['hari'], 0.1);

        $this->assertEqualsWithDelta(300.0, $komoditasMap['Gula Pasir']['jumlah'], 0.01);
        $this->assertEqualsWithDelta(10.0, $komoditasMap['Gula Pasir']['penggunaan_harian'], 0.01);

        $this->assertEqualsWithDelta(500.0, $komoditasMap['Minyak Goreng']['jumlah'], 0.01);
        $this->assertEqualsWithDelta(5.0, $komoditasMap['Minyak Goreng']['penggunaan_harian'], 0.01);

        // Satuan berbeda tidak dijumlahkan: kg (1000+300 = 1300) terpisah dari liter (500).
        $rekapSatuan = collect($kabBandung['rekap_satuan'])->keyBy('satuan');
        $this->assertCount(2, $rekapSatuan);
        $this->assertEqualsWithDelta(1300.0, $rekapSatuan['kg']['stok_tersedia'], 0.01);
        $this->assertEqualsWithDelta(30.0, $rekapSatuan['kg']['penggunaan_harian'], 0.01);
        $this->assertEqualsWithDelta(500.0, $rekapSatuan['liter']['stok_tersedia'], 0.01);
        $this->assertEqualsWithDelta(5.0, $rekapSatuan['liter']['penggunaan_harian'], 0.01);
        $this->assertEqualsWithDelta(1300.0, $kabBandung['stok_kg'], 0.01);

        // Wilayah yang hanya memiliki satuan liter tidak mencampur nilai liter ke stok_kg.
        $kotaBandung = $byKode['32.73'];
        $this->assertEqualsWithDelta(0.0, $kotaBandung['stok_kg'], 0.01);
        $this->assertCount(1, $kotaBandung['rekap_satuan']);
        $this->assertSame('liter', $kotaBandung['rekap_satuan'][0]['satuan']);
        $this->assertEqualsWithDelta(420.0, $kotaBandung['rekap_satuan'][0]['stok_tersedia'], 0.01);
    }

    public function test_pske_75_kelengkapan_gudang_ditampilkan_akurat(): void
    {
        $hariIni = Carbon::today();
        [$instansi, $pencatat] = $this->buatInstansiDanPencatat();

        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat', 'kode_induk' => null]);
        Wilayah::create(['kode' => '32.04', 'nama' => 'Kab. Bandung', 'kode_induk' => '32']);
        Wilayah::create(['kode' => '32.04.12', 'nama' => 'Dayeuhkolot', 'kode_induk' => '32.04']);
        Wilayah::create(['kode' => '32.73', 'nama' => 'Kota Bandung', 'kode_induk' => '32']);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);
        $gula = Komoditas::create(['nama' => 'Gula Pasir', 'satuan' => 'kg']);

        $gudangLengkap = Gudang::create([
            'kode_gudang' => 'GDG-LKP',
            'nama' => 'Gudang Lengkap',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. 1',
            'latitude' => '-6.98',
            'longitude' => '107.62',
            'aktif' => true,
        ]);
        $gudangSebagian = Gudang::create([
            'kode_gudang' => 'GDG-SBG',
            'nama' => 'Gudang Riwayat Kurang',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. 2',
            'latitude' => '-6.98',
            'longitude' => '107.63',
            'aktif' => true,
        ]);
        $gudangKosong = Gudang::create([
            'kode_gudang' => 'GDG-KSG',
            'nama' => 'Gudang Tanpa Stok',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. 3',
            'latitude' => '-6.98',
            'longitude' => '107.64',
            'aktif' => true,
        ]);

        // Gudang 1: seluruh stok punya riwayat >= 30 hari (40 hari).
        $this->buatStokDenganPenyaluran($gudangLengkap, $beras, $pencatat, 1000, 300, 40, $hariIni, 'LKP-BRS');
        // Gudang 2: beras sudah 40 hari, tetapi gula baru 10 hari -> belum lengkap untuk semua komoditas.
        $this->buatStokDenganPenyaluran($gudangSebagian, $beras, $pencatat, 1000, 300, 40, $hariIni, 'SBG-BRS');
        $this->buatStokDenganPenyaluran($gudangSebagian, $gula, $pencatat, 200, 50, 10, $hariIni, 'SBG-GLA');

        // Semua komoditas: 1 dari 3 gudang lengkap.
        $resSemua = $this->getJson('/api/peta?level=2&kode_induk=32');
        $resSemua->assertOk();
        $kab = collect($resSemua->json('wilayah'))->keyBy('kode_wilayah')['32.04'];
        $kotaTanpaGudang = collect($resSemua->json('wilayah'))->keyBy('kode_wilayah')['32.73'];

        $this->assertSame(3, $kab['jumlah_gudang']);
        $this->assertSame(1, $kab['jumlah_gudang_lengkap']);
        $this->assertSame([
            'lengkap' => 1,
            'total' => 3,
            'teks' => '1 dari 3 gudang lengkap',
        ], $kab['kelengkapan_gudang']);

        // Wilayah tanpa gudang.
        $this->assertSame([
            'lengkap' => 0,
            'total' => 0,
            'teks' => 'Belum ada gudang melayani',
        ], $kotaTanpaGudang['kelengkapan_gudang']);

        // Filter khusus Beras: Gudang 1 & Gudang 2 sama-sama lengkap (>= 30 hari untuk beras) -> 2 dari 3 gudang lengkap.
        $resBeras = $this->getJson('/api/peta?level=2&kode_induk=32&komoditas_id='.$beras->id);
        $resBeras->assertOk();
        $kabBeras = collect($resBeras->json('wilayah'))->keyBy('kode_wilayah')['32.04'];

        $this->assertSame(2, $kabBeras['jumlah_gudang_lengkap']);
        $this->assertSame('2 dari 3 gudang lengkap', $kabBeras['kelengkapan_gudang']['teks']);
    }

    public function test_pske_76_skenario_kebutuhan_teoretis_terpisah_dan_berlabel(): void
    {
        $hariIni = Carbon::today();
        [$instansi, $pencatat] = $this->buatInstansiDanPencatat();

        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat', 'kode_induk' => null, 'jumlah_penduduk' => 1000000]);
        Wilayah::create(['kode' => '32.04', 'nama' => 'Kab. Bandung', 'kode_induk' => '32', 'jumlah_penduduk' => 100000]);
        Wilayah::create(['kode' => '32.73', 'nama' => 'Kota Bandung', 'kode_induk' => '32', 'jumlah_penduduk' => null]);

        $gudangKab = Gudang::create([
            'kode_gudang' => 'GDG-KAB',
            'nama' => 'Gudang Kab. Bandung',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04',
            'alamat' => 'Jl. Soreang',
            'latitude' => '-7.02',
            'longitude' => '107.51',
            'aktif' => true,
        ]);
        $gudangKota = Gudang::create([
            'kode_gudang' => 'GDG-KOTA',
            'nama' => 'Gudang Kota Bandung',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.73',
            'alamat' => 'Jl. Arjuna',
            'latitude' => '-6.91',
            'longitude' => '107.59',
            'aktif' => true,
        ]);

        $beras = new Komoditas(['nama' => 'Beras Medium', 'satuan' => 'kg']);
        $beras->forceFill(['kebutuhan_per_kapita_harian' => '0.250', 'aktif' => true])->save();

        $garam = new Komoditas(['nama' => 'Garam Dapur', 'satuan' => 'kg']);
        $garam->forceFill(['kebutuhan_per_kapita_harian' => null, 'aktif' => true])->save();

        // Stok 50.000 kg dengan penyaluran aktual 1.000 kg/hari -> aktual 50 hari (AMAN),
        // sedangkan kebutuhan teoretis = 100.000 * 0,25 = 25.000 kg/hari -> teoretis 2 hari (KRITIS).
        $this->buatStokDenganPenyaluran($gudangKab, $beras, $pencatat, 50000, 30000, 40, $hariIni, 'KAB-BRS');
        $this->buatStokDenganPenyaluran($gudangKab, $garam, $pencatat, 500, 300, 40, $hariIni, 'KAB-GRM');
        $this->buatStokDenganPenyaluran($gudangKota, $beras, $pencatat, 10000, 3000, 40, $hariIni, 'KTA-BRS');

        $res = $this->getJson('/api/peta?level=2&kode_induk=32');
        $res->assertOk();

        $byKode = collect($res->json('wilayah'))->keyBy('kode_wilayah');
        $kab = $byKode['32.04'];
        $kota = $byKode['32.73'];

        // Aktual tidak tercampur dengan teoretis.
        $komoditasAktual = collect($kab['komoditas'])->keyBy('nama');
        $this->assertSame('aman', $komoditasAktual['Beras Medium']['status']);
        $this->assertEqualsWithDelta(50.0, $komoditasAktual['Beras Medium']['hari'], 0.1);
        $this->assertEqualsWithDelta(1000.0, $komoditasAktual['Beras Medium']['penggunaan_harian'], 0.01);

        // Skenario kebutuhan teoretis tampil terpisah & berlabel.
        $teoretis = $kab['skenario_teoretis'];
        $this->assertSame('Skenario kebutuhan teoretis', $teoretis['label']);
        $this->assertSame(100000, $teoretis['jumlah_penduduk']);

        $teoretisMap = collect($teoretis['komoditas'])->keyBy('nama');
        $this->assertTrue($teoretisMap['Beras Medium']['tersedia']);
        $this->assertEqualsWithDelta(25000.0, $teoretisMap['Beras Medium']['kebutuhan_harian'], 0.01);
        $this->assertEqualsWithDelta(2.0, $teoretisMap['Beras Medium']['hari'], 0.1);
        $this->assertSame('kritis', $teoretisMap['Beras Medium']['status']);

        // Komoditas tanpa kebutuhan_per_kapita_harian memberi pesan jelas.
        $this->assertFalse($teoretisMap['Garam Dapur']['tersedia']);
        $this->assertNull($teoretisMap['Garam Dapur']['kebutuhan_harian']);
        $this->assertSame('Standar kebutuhan per kapita belum diatur.', $teoretisMap['Garam Dapur']['pesan']);

        // Wilayah tanpa jumlah penduduk memberi pesan jelas.
        $kotaTeoretis = $kota['skenario_teoretis']['komoditas'][0];
        $this->assertFalse($kotaTeoretis['tersedia']);
        $this->assertSame('Jumlah penduduk wilayah belum tersedia.', $kotaTeoretis['pesan']);
    }

    public function test_beranda_layar_m03_memuat_elemen_detail_dan_payload_pske_73(): void
    {
        $this->seed(DataSimulasiSeeder::class);

        $res = $this->get('/');
        $res->assertOk();
        $res->assertSee('id="detail-teoretis-section"', false);
        $res->assertSee('Skenario kebutuhan teoretis');
        $res->assertSee('data-detail="kelengkapan"', false);
        $res->assertSee('data-detail="teoretis-komoditas"', false);
        $res->assertSee('"rekap_satuan"', false);
        $res->assertSee('"kelengkapan_gudang"', false);
        $res->assertSee('"skenario_teoretis"', false);
        $res->assertSee('"penggunaan_harian"', false);
    }

    public function test_kebutuhan_harian_tersedia_meski_stok_wilayah_belum_tercatat(): void
    {
        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat', 'kode_induk' => null, 'jumlah_penduduk' => 1000]);
        $beras = new Komoditas(['nama' => 'Beras Medium', 'satuan' => 'kg']);
        $beras->forceFill(['kebutuhan_per_kapita_harian' => '0.250', 'aktif' => true])->save();

        $url = '/api/peta?level=1&komoditas_id='.$beras->id.'&indikator=kebutuhan';
        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('wilayah.0.status', 'tanpa_data')
            ->assertJsonPath('wilayah.0.komoditas', [])
            ->assertJsonPath('wilayah.0.indikator_kebutuhan.status', 'netral')
            ->assertJsonPath('wilayah.0.skenario_teoretis.komoditas.0.kebutuhan_harian', 250)
            ->assertJsonPath('wilayah.0.skenario_teoretis.komoditas.0.hari', null)
            ->assertJsonPath('wilayah.0.skenario_teoretis.komoditas.0.status', 'tanpa_data')
            ->assertJsonPath('wilayah.0.skenario_teoretis.komoditas.0.pesan', 'Belum ada stok tercatat.');

        $laporan = Laporan::create([
            'kode_laporan' => 'LAP-KEBUTUHAN-TANPA-STOK',
            'pelapor_id' => User::factory()->kepalaWilayah('32')->create()->id,
            'kode_wilayah' => '32',
            'jenis' => 'KEKURANGAN_STOK',
            'deskripsi' => 'Kebutuhan beras sebelum stok tercatat.',
            'urgensi' => 'DARURAT',
            'status' => Laporan::STATUS_DIAJUKAN,
            'dibuat_pada' => now(),
        ]);
        $laporan->detail()->create(['komoditas_id' => $beras->id, 'jumlah_dibutuhkan' => 12]);

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('wilayah.0.indikator_kebutuhan.kebutuhan_harian', 250)
            ->assertJsonPath('wilayah.0.indikator_kebutuhan.hari_teoretis', null)
            ->assertJsonPath('wilayah.0.indikator_kebutuhan.status', 'kritis');
    }

    public function test_periode_demo_satu_hari_menghitung_penyaluran_pada_tanggal_acuan_saja(): void
    {
        $acuan = Carbon::today();
        [$instansi, $pencatat] = $this->buatInstansiDanPencatat();
        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat', 'kode_induk' => null]);
        $gudang = Gudang::create([
            'nama' => 'Gudang Demo',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32',
            'alamat' => 'Bandung',
            'latitude' => '-6.91',
            'longitude' => '107.59',
            'aktif' => true,
        ]);
        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);
        $stok = $this->buatStokDenganPenyaluran($gudang, $beras, $pencatat, 50, 99, 1, $acuan, 'DEMO-KEMARIN');
        $stok->mutasi()->create([
            'jenis' => MutasiStok::JENIS_PENYALURAN,
            'jumlah' => '10',
            'saldo_setelah' => '50',
            'waktu' => $acuan->copy()->setHour(8)->format('Y-m-d H:i:s.000'),
            'pencatat_id' => $pencatat->id,
            'ref_operasi' => 'DEMO-HARI-INI',
        ]);

        $this->getJson('/api/peta?level=1')
            ->assertOk()
            ->assertJsonPath('periode_riwayat_hari', 30)
            ->assertJsonPath('wilayah.0.status', 'riwayat_kurang');

        config(['kawan_pangan.estimasi_hari_riwayat' => 1]);
        $this->getJson('/api/peta?level=1')
            ->assertOk()
            ->assertJsonPath('periode_riwayat_hari', 1)
            ->assertJsonPath('wilayah.0.komoditas.0.penggunaan_harian', 10)
            ->assertJsonPath('wilayah.0.hari', 5)
            ->assertJsonPath('wilayah.0.status', 'kritis')
            ->assertJsonPath('wilayah.0.jumlah_gudang_lengkap', 1);
    }

    /**
     * @return array{0: Instansi, 1: User}
     */
    private function buatInstansiDanPencatat(): array
    {
        $instansi = Instansi::create([
            'nama' => 'Bulog Pengujian',
            'alamat' => 'Bandung',
            'latitude' => '-6.9175000',
            'longitude' => '107.6191000',
            'aktif' => true,
        ]);

        $pencatat = User::factory()->create([
            'role' => Role::BadanResmi,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansi->id,
        ]);

        return [$instansi, $pencatat];
    }

    private function buatStokDenganPenyaluran(
        Gudang $gudang,
        Komoditas $komoditas,
        User $pencatat,
        float $stokKg,
        float $penyaluran30Hari,
        int $umurHari,
        Carbon $acuan,
        string $refPrefix,
    ): Stok {
        $stok = Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $komoditas->id,
            'jumlah_fisik_layak' => number_format($stokKg, 3, '.', ''),
            'mulai_pencatatan_lengkap' => $acuan->copy()->subDays($umurHari - 1)->toDateString(),
            'diperbarui_pada' => $acuan,
        ]);

        if ($penyaluran30Hari > 0) {
            MutasiStok::create([
                'stok_id' => $stok->id,
                'jenis' => MutasiStok::JENIS_PENYALURAN,
                'jumlah' => number_format($penyaluran30Hari, 3, '.', ''),
                'saldo_setelah' => number_format($stokKg, 3, '.', ''),
                'waktu' => $acuan->copy()->subDays(1)->format('Y-m-d H:i:s.000'),
                'ref_operasi' => "{$refPrefix}-SALUR",
                'pencatat_id' => $pencatat->id,
            ]);
        }

        return $stok;
    }
}
