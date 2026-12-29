<?php

namespace Tests\Feature\Peta;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\CakupanGudang;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\MutasiStok;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Indikator stok dan kebutuhan harus bercerita sama di setiap level peta.
 * Stok satu gudang dibagi menurut penduduk semua wilayah yang dilayaninya,
 * bukan dihitung utuh untuk setiap kecamatan.
 */
class SinkronIndikatorPetaTest extends TestCase
{
    use RefreshDatabase;

    private Instansi $instansi;

    private User $pencatat;

    private Komoditas $beras;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // Provinsi berpenduduk 1.000 jiwa: Barat 600 (400 + 200) dan Timur 400.
        foreach ([
            ['11', 'Aceh', null, 1000],
            ['11.05', 'Aceh Barat', '11', 600],
            ['11.06', 'Aceh Timur', '11', 400],
            ['11.05.01', 'Johan Pahlawan', '11.05', 400],
            ['11.05.02', 'Samatiga', '11.05', 200],
            ['11.06.01', 'Darul Aman', '11.06', 400],
        ] as [$kode, $nama, $induk, $penduduk]) {
            Wilayah::create(['kode' => $kode, 'nama' => $nama, 'kode_induk' => $induk, 'jumlah_penduduk' => $penduduk]);
        }
        Wilayah::create(['kode' => '11.05.02.2001', 'nama' => 'Suak Timah', 'kode_induk' => '11.05.02', 'jumlah_penduduk' => 50])
            ->forceFill(['lat' => '4.2000000', 'lng' => '96.0500000'])
            ->save();

        $this->instansi = Instansi::create([
            'nama' => 'Bulog Aceh', 'alamat' => 'Banda Aceh', 'latitude' => '5.5500000', 'longitude' => '95.3200000', 'aktif' => true,
        ]);
        $this->pencatat = User::factory()->create([
            'role' => Role::BadanResmi, 'status' => StatusAkun::Aktif, 'instansi_id' => $this->instansi->id,
        ]);

        $this->beras = $this->buatKomoditas('Beras', '0.250');
    }

    public function test_status_stok_dan_kebutuhan_sama_di_provinsi_kabupaten_kecamatan_dan_desa(): void
    {
        // Kebutuhan 1.000 jiwa x 0,25 = 250 kg/hari, sama dengan penyaluran nyata: 1.750 kg cukup 7 hari.
        $gudang = $this->buatGudang('11', ['11.05.01', '11.05.02', '11.06.01']);
        $this->buatStok($gudang, $this->beras, 1750, 7500);

        foreach (['level=1', 'level=2&kode_induk=11', 'level=3&kode_induk=11.05', 'level=3&kode_induk=11.06'] as $query) {
            $wilayah = $this->getJson('/api/peta?'.$query)->assertOk()->json('wilayah');
            $this->assertNotEmpty($wilayah);

            foreach ($wilayah as $w) {
                $this->assertSame('kritis', $w['indikator_stok']['status'], $w['nama']);
                $this->assertSame('kritis', $w['indikator_kebutuhan']['status'], $w['nama']);
                $this->assertEqualsWithDelta(7.0, $w['indikator_stok']['hari'], 0.01, $w['nama']);
                $this->assertEqualsWithDelta(7.0, $w['indikator_kebutuhan']['hari_teoretis'], 0.01, $w['nama']);
            }
        }

        $desa = $this->getJson('/api/peta/desa?kode_kecamatan=11.05.02')->assertOk()->json('desa.0');
        $this->assertSame('kritis', $desa['indikator_stok']['status']);
        $this->assertSame('kritis', $desa['indikator_kebutuhan']['status']);
        $this->assertEqualsWithDelta(7.0, $desa['indikator_kebutuhan']['hari_teoretis'], 0.01);
        $this->assertEqualsWithDelta(12.5, $desa['indikator_kebutuhan']['kebutuhan_harian'], 0.01);
    }

    public function test_bagian_stok_seluruh_wilayah_berjumlah_sama_dengan_stok_gudang(): void
    {
        $gudang = $this->buatGudang('11', ['11.05.01', '11.05.02', '11.06.01']);
        $this->buatStok($gudang, $this->beras, 1750, 7500);

        $bagian = collect(['11.05', '11.06'])
            ->flatMap(fn (string $induk) => $this->getJson('/api/peta?level=3&kode_induk='.$induk)->json('wilayah'))
            ->mapWithKeys(fn (array $w) => [$w['kode_wilayah'] => $w['skenario_teoretis']['komoditas'][0]['bagian_stok']]);

        $this->assertEqualsWithDelta(700.0, $bagian['11.05.01'], 0.01);
        $this->assertEqualsWithDelta(350.0, $bagian['11.05.02'], 0.01);
        $this->assertEqualsWithDelta(700.0, $bagian['11.06.01'], 0.01);
        $this->assertEqualsWithDelta(1750.0, $bagian->sum(), 0.01);
    }

    public function test_wilayah_yang_dilayani_dua_gudang_menjumlahkan_bagian_dari_masing_masing_gudang(): void
    {
        $utama = $this->buatGudang('11', ['11.05.01', '11.05.02', '11.06.01']);
        $this->buatStok($utama, $this->beras, 1750, 7500);
        $pendukung = $this->buatGudang('11', ['11.05.02']);
        $this->buatStok($pendukung, $this->beras, 1000, 3000);

        $kecamatan = collect($this->getJson('/api/peta?level=3&kode_induk=11.05')->json('wilayah'))->keyBy('kode_wilayah');

        // Samatiga: 1.750 x 200/1.000 + 1.000 = 1.350 kg untuk 50 kg/hari = 27 hari.
        $this->assertEqualsWithDelta(27.0, $kecamatan['11.05.02']['indikator_kebutuhan']['hari_teoretis'], 0.01);
        $this->assertSame('waspada', $kecamatan['11.05.02']['indikator_kebutuhan']['status']);
        $this->assertEqualsWithDelta(7.0, $kecamatan['11.05.01']['indikator_kebutuhan']['hari_teoretis'], 0.01);
    }

    public function test_penduduk_kabupaten_tanpa_daftar_kecamatan_tetap_ikut_membagi_stok(): void
    {
        // Data impor bisa mencatat cakupan memakai kode kabupaten bila daftar kecamatannya belum ada.
        Wilayah::create(['kode' => '11.72', 'nama' => 'Kota Sabang', 'kode_induk' => '11', 'jumlah_penduduk' => 1000]);
        $gudang = $this->buatGudang('11', ['11.05.01', '11.05.02', '11.06.01']);
        DB::table('cakupan_gudang')->insert(['gudang_id' => $gudang->id, 'kode_kecamatan' => '11.72', 'is_utama' => false]);
        $this->buatStok($gudang, $this->beras, 3500, 15000);

        foreach (['level=2&kode_induk=11', 'level=3&kode_induk=11.05'] as $query) {
            foreach ($this->getJson('/api/peta?'.$query)->json('wilayah') as $w) {
                $this->assertEqualsWithDelta(7.0, $w['indikator_stok']['hari'], 0.01, $w['nama']);
                $this->assertEqualsWithDelta(7.0, $w['indikator_kebutuhan']['hari_teoretis'], 0.01, $w['nama']);
            }
        }
    }

    public function test_marker_desa_memakai_komoditas_terburuk_seperti_kecamatannya(): void
    {
        $gudang = $this->buatGudang('11', ['11.05.01', '11.05.02', '11.06.01']);
        $this->buatStok($gudang, $this->beras, 25000, 7500);
        $this->buatStok($gudang, $this->buatKomoditas('Gula', '0.100'), 700, 3000);

        $kecamatan = collect($this->getJson('/api/peta?level=3&kode_induk=11.05')->json('wilayah'))->keyBy('kode_wilayah')['11.05.02'];
        $desa = $this->getJson('/api/peta/desa?kode_kecamatan=11.05.02')->json('desa.0');

        $this->assertSame('kritis', $kecamatan['indikator_kebutuhan']['status']);
        $this->assertSame($kecamatan['indikator_kebutuhan']['status'], $desa['indikator_kebutuhan']['status']);
        $this->assertEqualsWithDelta(7.0, $desa['indikator_kebutuhan']['hari_teoretis'], 0.01);
    }

    private function buatKomoditas(string $nama, string $perKapita): Komoditas
    {
        $komoditas = new Komoditas(['nama' => $nama, 'satuan' => 'kg']);
        $komoditas->forceFill(['kebutuhan_per_kapita_harian' => $perKapita, 'aktif' => true])->save();

        return $komoditas;
    }

    /** @param  list<string>  $cakupan */
    private function buatGudang(string $kodeWilayah, array $cakupan): Gudang
    {
        $gudang = Gudang::create([
            'nama' => 'Gudang '.(Gudang::count() + 1),
            'instansi_id' => $this->instansi->id,
            'kode_wilayah' => $kodeWilayah,
            'alamat' => 'Banda Aceh',
            'latitude' => '5.55',
            'longitude' => '95.32',
            'aktif' => true,
        ]);
        foreach ($cakupan as $kode) {
            CakupanGudang::create(['gudang_id' => $gudang->id, 'kode_kecamatan' => $kode, 'is_utama' => false]);
        }

        return $gudang;
    }

    private function buatStok(Gudang $gudang, Komoditas $komoditas, int $stokKg, int $penyaluran30Hari): void
    {
        $stok = Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $komoditas->id,
            'jumlah_fisik_layak' => $stokKg,
            'mulai_pencatatan_lengkap' => Carbon::today()->subDays(39)->toDateString(),
            'diperbarui_pada' => now(),
        ]);
        MutasiStok::create([
            'stok_id' => $stok->id,
            'jenis' => MutasiStok::JENIS_PENYALURAN,
            'jumlah' => $penyaluran30Hari,
            'saldo_setelah' => $stokKg,
            'waktu' => Carbon::today()->subDay()->format('Y-m-d H:i:s.000'),
            'ref_operasi' => 'SINKRON-'.$stok->id,
            'pencatat_id' => $this->pencatat->id,
        ]);
    }
}
