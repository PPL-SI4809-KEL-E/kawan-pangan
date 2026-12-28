<?php

namespace Tests\Feature\Peta;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\DetailLaporan;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\User;
use App\Models\Wilayah;
use Database\Seeders\DataSimulasiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MarkerDesaDanIndikatorPetaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_api_marker_desa_mengembalikan_desa_berkoordinat_dan_mengabaikan_desa_tanpa_koordinat(): void
    {
        $this->seed(DataSimulasiSeeder::class);

        // Tambah desa tanpa koordinat: tidak boleh ikut muncul sebagai marker.
        Wilayah::create([
            'kode' => '32.04.12.2099',
            'nama' => 'Desa Tanpa Koordinat',
            'kode_induk' => '32.04.12',
            'jumlah_penduduk' => 5000,
        ]);

        $res = $this->getJson('/api/peta/desa');
        $res->assertOk()
            ->assertJsonStructure([
                'kode_kecamatan',
                'kode_induk',
                'komoditas_id',
                'total_desa',
                'daftar_kecamatan' => [
                    '*' => ['kode', 'nama', 'kode_induk', 'jumlah_desa'],
                ],
                'desa' => [
                    '*' => [
                        'id',
                        'kode_wilayah',
                        'nama',
                        'kode_kecamatan',
                        'nama_kecamatan',
                        'lat',
                        'lng',
                        'jumlah_penduduk',
                        'indikator_stok' => ['status', 'hari', 'stok_kg', 'jumlah_gudang'],
                        'indikator_kebutuhan' => ['status', 'kebutuhan_harian', 'kebutuhan_laporan', 'hari_teoretis'],
                        'indikator_laporan' => ['status', 'jumlah_aktif', 'jumlah_kritis', 'urgensi_tertinggi'],
                    ],
                ],
            ]);

        $kodeDesa = collect($res->json('desa'))->pluck('kode_wilayah')->all();
        $this->assertContains('32.04.12.2001', $kodeDesa);
        $this->assertContains('32.04.12.2002', $kodeDesa);
        $this->assertContains('32.04.13.2001', $kodeDesa);
        $this->assertNotContains('32.04.12.2099', $kodeDesa);
        $this->assertSame(count($kodeDesa), $res->json('total_desa'));
    }

    public function test_api_marker_desa_dapat_difilter_per_kecamatan_dan_per_induk_kabupaten(): void
    {
        $this->seed(DataSimulasiSeeder::class);

        $resKec = $this->getJson('/api/peta/desa?kode_kecamatan=32.04.12');
        $resKec->assertOk()
            ->assertJsonPath('kode_kecamatan', '32.04.12')
            ->assertJsonPath('total_desa', 2);

        $kodeDesaKec = collect($resKec->json('desa'))->pluck('kode_wilayah')->all();
        $this->assertEqualsCanonicalizing(['32.04.12.2001', '32.04.12.2002'], $kodeDesaKec);
        $this->assertNotContains('32.04.13.2001', $kodeDesaKec);
        $this->assertNotContains('32.73.01.1001', $kodeDesaKec);

        $resKab = $this->getJson('/api/peta/desa?kode_induk=32.04');
        $resKab->assertOk()
            ->assertJsonPath('kode_induk', '32.04')
            ->assertJsonPath('total_desa', 3);

        $kodeDesaKab = collect($resKab->json('desa'))->pluck('kode_wilayah')->all();
        $this->assertEqualsCanonicalizing(['32.04.12.2001', '32.04.12.2002', '32.04.13.2001'], $kodeDesaKab);

        // Parameter kecamatan/induk tidak valid ditolak 422.
        $this->getJson('/api/peta/desa?kode_kecamatan=32.04')->assertStatus(422);
        $this->getJson('/api/peta/desa?kode_kecamatan=99.99.99')->assertStatus(422);
        $this->getJson('/api/peta/desa?kode_induk=32.04.12.2001')->assertStatus(422);
    }

    public function test_indikator_laporan_dan_kebutuhan_desa_menghitung_laporan_aktif_urgensi_dan_abaikan_nonaktif(): void
    {
        $this->seed(DataSimulasiSeeder::class);
        Laporan::query()->delete();

        $pelapor = User::factory()->create([
            'role' => Role::KepalaWilayah,
            'status' => StatusAkun::Aktif,
            'kode_wilayah' => '32.04.12',
        ]);
        $beras = Komoditas::where('nama', 'Beras Medium')->first() ?? Komoditas::firstOrFail();

        $lapDarurat = Laporan::create([
            'kode_laporan' => 'LAP-DESA-001',
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => '32.04.12.2001',
            'jenis' => 'BENCANA',
            'deskripsi' => 'Banjir merendam permukiman.',
            'urgensi' => 'DARURAT',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(),
        ]);
        DetailLaporan::create([
            'laporan_id' => $lapDarurat->id,
            'komoditas_id' => $beras->id,
            'jumlah_dibutuhkan' => '250.000',
        ]);

        $lapSedang = Laporan::create([
            'kode_laporan' => 'LAP-DESA-002',
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => '32.04.12.2001',
            'jenis' => 'KEKURANGAN_STOK',
            'deskripsi' => 'Tambahan kebutuhan harian.',
            'urgensi' => 'SEDANG',
            'status' => Laporan::STATUS_DIAJUKAN,
            'dibuat_pada' => now(),
        ]);
        DetailLaporan::create([
            'laporan_id' => $lapSedang->id,
            'komoditas_id' => $beras->id,
            'jumlah_dibutuhkan' => '100.000',
        ]);

        // Status DRAF, DITOLAK, dan SELESAI tidak boleh dihitung sebagai laporan aktif.
        foreach ([
            ['LAP-DESA-DRAF', Laporan::STATUS_DRAF],
            ['LAP-DESA-TOLAK', Laporan::STATUS_DITOLAK],
            ['LAP-DESA-SELESAI', Laporan::STATUS_SELESAI],
        ] as [$kodeLap, $statusLap]) {
            Laporan::create([
                'kode_laporan' => $kodeLap,
                'pelapor_id' => $pelapor->id,
                'kode_wilayah' => '32.04.12.2001',
                'jenis' => 'RAWAN_PANGAN',
                'deskripsi' => 'Nonaktif.',
                'urgensi' => 'DARURAT',
                'status' => $statusLap,
                'dibuat_pada' => now(),
            ]);
        }

        Laporan::create([
            'kode_laporan' => 'LAP-DESA-003',
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => '32.04.12.2002',
            'jenis' => 'KEKURANGAN_STOK',
            'deskripsi' => 'Kebutuhan warga Sukapura.',
            'urgensi' => 'SEDANG',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(),
        ]);

        $res = $this->getJson('/api/peta/desa?kode_kecamatan=32.04.12');
        $res->assertOk();

        $desaMap = collect($res->json('desa'))->keyBy('kode_wilayah');

        $citeureup = $desaMap->get('32.04.12.2001');
        $this->assertSame('kritis', $citeureup['indikator_laporan']['status']);
        $this->assertSame(2, $citeureup['indikator_laporan']['jumlah_aktif']);
        $this->assertSame(1, $citeureup['indikator_laporan']['jumlah_kritis']);
        $this->assertSame('DARURAT', $citeureup['indikator_laporan']['urgensi_tertinggi']);
        $this->assertEquals(350.0, $citeureup['indikator_kebutuhan']['kebutuhan_laporan']);

        $sukapura = $desaMap->get('32.04.12.2002');
        $this->assertSame('waspada', $sukapura['indikator_laporan']['status']);
        $this->assertSame(1, $sukapura['indikator_laporan']['jumlah_aktif']);
        $this->assertSame(0, $sukapura['indikator_laporan']['jumlah_kritis']);
        $this->assertSame('SEDANG', $sukapura['indikator_laporan']['urgensi_tertinggi']);
    }

    public function test_api_peta_choropleth_mendukung_pilihan_indikator_dan_agregasi_laporan_lintas_level(): void
    {
        $this->seed(DataSimulasiSeeder::class);
        Laporan::query()->delete();

        $pelapor = User::factory()->create([
            'role' => Role::KepalaWilayah,
            'status' => StatusAkun::Aktif,
            'kode_wilayah' => '32.04.12',
        ]);
        $beras = Komoditas::where('nama', 'Beras Medium')->first() ?? Komoditas::firstOrFail();

        $lapDesaKabBandung = Laporan::create([
            'kode_laporan' => 'LAP-ROLLUP-01',
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => '32.04.12.2001',
            'jenis' => 'BENCANA',
            'deskripsi' => 'Darurat pangan desa Citeureup.',
            'urgensi' => 'DARURAT',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(),
        ]);
        DetailLaporan::create([
            'laporan_id' => $lapDesaKabBandung->id,
            'komoditas_id' => $beras->id,
            'jumlah_dibutuhkan' => '500.000',
        ]);

        Laporan::create([
            'kode_laporan' => 'LAP-ROLLUP-02',
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => '32.73.01.1001',
            'jenis' => 'KEKURANGAN_STOK',
            'deskripsi' => 'Permintaan rutin rendah.',
            'urgensi' => 'RENDAH',
            'status' => Laporan::STATUS_DIAJUKAN,
            'dibuat_pada' => now(),
        ]);

        // Level 3: Kecamatan di Kab. Bandung dengan indikator=laporan.
        $resLv3 = $this->getJson('/api/peta?level=3&kode_induk=32.04&indikator=laporan');
        $resLv3->assertOk()
            ->assertJsonPath('indikator', 'laporan')
            ->assertJsonPath('daftar_indikator', ['stok', 'kebutuhan', 'laporan']);

        $kecMap = collect($resLv3->json('wilayah'))->keyBy('kode_wilayah');
        $this->assertSame('kritis', $kecMap['32.04.12']['indikator_laporan']['status']);
        $this->assertSame('DARURAT', $kecMap['32.04.12']['indikator_laporan']['urgensi_tertinggi']);
        $this->assertEquals(500.0, $kecMap['32.04.12']['indikator_kebutuhan']['kebutuhan_laporan']);
        $this->assertSame('netral', $kecMap['32.04.14']['indikator_laporan']['status']);
        $this->assertSame(0, $kecMap['32.04.14']['indikator_laporan']['jumlah_aktif']);

        // Level 2: Laporan desa otomatis naik (roll-up) ke kabupaten/kota.
        $resLv2 = $this->getJson('/api/peta?level=2&kode_induk=32&indikator=kebutuhan');
        $resLv2->assertOk()->assertJsonPath('indikator', 'kebutuhan');

        $kabMap = collect($resLv2->json('wilayah'))->keyBy('kode_wilayah');
        $this->assertSame('kritis', $kabMap['32.04']['indikator_laporan']['status']);
        $this->assertSame('aman', $kabMap['32.73']['indikator_laporan']['status']);
        $this->assertArrayHasKey('indikator_stok', $kabMap['32.04']);
        $this->assertArrayHasKey('indikator_kebutuhan', $kabMap['32.04']);

        // Pilihan indikator tidak sah ditolak 422.
        $this->getJson('/api/peta?level=1&indikator=tidak_valid')
            ->assertStatus(422)
            ->assertJsonValidationErrors('indikator');
    }

    public function test_beranda_menampilkan_kontrol_marker_desa_filter_kecamatan_dan_pemilih_indikator_beserta_legenda(): void
    {
        $this->seed(DataSimulasiSeeder::class);

        $this->get('/')
            ->assertOk()
            ->assertSee('id="peta-indikator-bar"', false)
            ->assertSee('data-indikator="stok"', false)
            ->assertSee('data-indikator="kebutuhan"', false)
            ->assertSee('data-indikator="laporan"', false)
            ->assertSee('id="toggle-desa"', false)
            ->assertSee('Marker desa')
            ->assertSee('id="peta-filter-kecamatan"', false)
            ->assertSee('Semua kecamatan (marker desa)')
            ->assertSee('data-legend-label="kritis"', false)
            ->assertSee('data-legend-hint="kritis"', false)
            ->assertSee('data-legend-label="waspada"', false)
            ->assertSee('data-legend-label="aman"', false);
    }

    public function test_endpoint_marker_desa_menggunakan_query_batch_terbatas_tanpa_n_plus_one(): void
    {
        $this->seed(DataSimulasiSeeder::class);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/peta/desa')->assertOk();

        $jumlahQuery = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(15, $jumlahQuery);
    }
}
