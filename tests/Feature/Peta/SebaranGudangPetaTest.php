<?php

namespace Tests\Feature\Peta;

use App\Models\CakupanGudang;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian PBI-28 · PSKE-145: Sebaran gudang, radius jangkauan, dan penandaan kecamatan belum tercakup di peta.
 */
class SebaranGudangPetaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_api_peta_mengirim_marker_gudang_radius_dan_menandai_kecamatan_belum_tercakup(): void
    {
        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat', 'kode_induk' => null]);
        Wilayah::create(['kode' => '32.04', 'nama' => 'Kab. Bandung', 'kode_induk' => '32']);
        Wilayah::create(['kode' => '32.04.12', 'nama' => 'Dayeuhkolot', 'kode_induk' => '32.04']);
        Wilayah::create(['kode' => '32.04.13', 'nama' => 'Bojongsoang', 'kode_induk' => '32.04']);
        Wilayah::create(['kode' => '32.04.14', 'nama' => 'Baleendah', 'kode_induk' => '32.04']);

        $instansi = Instansi::create([
            'nama' => 'Perum Bulog Jabar',
            'alamat' => 'Jl. Soekarno Hatta',
            'latitude' => -6.95,
            'longitude' => 107.63,
        ]);

        // Gudang aktif dengan radius khusus 22.5 km, mencakup Dayeuhkolot & Bojongsoang (Baleendah tidak tercakup)
        $gudangAktif = Gudang::create([
            'nama' => 'Gudang Utama Dayeuhkolot',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Raya Dayeuhkolot',
            'latitude' => -6.9812345,
            'longitude' => 107.6212345,
            'radius_km' => 22.50,
            'aktif' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangAktif->id,
            'kode_kecamatan' => '32.04.12',
            'is_utama' => true,
        ]);
        CakupanGudang::create([
            'gudang_id' => $gudangAktif->id,
            'kode_kecamatan' => '32.04.13',
            'is_utama' => false,
        ]);

        // Gudang aktif tanpa radius_km -> pakai radius bawaan 15 km
        Gudang::create([
            'nama' => 'Gudang Pendukung Bojongsoang',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.13',
            'alamat' => 'Jl. Bojongsoang',
            'latitude' => -6.9750000,
            'longitude' => 107.6350000,
            'radius_km' => null,
            'aktif' => true,
        ]);

        // Gudang nonaktif -> tidak boleh tampil di peta
        Gudang::create([
            'nama' => 'Gudang Nonaktif Baleendah',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.14',
            'alamat' => 'Jl. Baleendah',
            'latitude' => -7.0010000,
            'longitude' => 107.6300000,
            'radius_km' => 10.00,
            'aktif' => false,
        ]);

        $res = $this->getJson('/api/peta?level=3&kode_induk=32.04');
        $res->assertOk()
            ->assertJsonPath('ringkasan_cakupan.jumlah_gudang', 2)
            ->assertJsonPath('ringkasan_cakupan.tercakup', 2)
            ->assertJsonPath('ringkasan_cakupan.belum_tercakup', 1);

        // Verifikasi marker gudang & radius
        $gudangByNama = collect($res->json('gudang'))->keyBy('nama');
        $this->assertTrue($gudangByNama->has('Gudang Utama Dayeuhkolot'));
        $this->assertTrue($gudangByNama->has('Gudang Pendukung Bojongsoang'));
        $this->assertFalse($gudangByNama->has('Gudang Nonaktif Baleendah'));

        $this->assertEqualsWithDelta(22.5, $gudangByNama['Gudang Utama Dayeuhkolot']['radius_km'], 0.01);
        $this->assertFalse($gudangByNama['Gudang Utama Dayeuhkolot']['radius_bawaan']);
        $this->assertSame('Perum Bulog Jabar', $gudangByNama['Gudang Utama Dayeuhkolot']['instansi']);
        $this->assertSame(2, $gudangByNama['Gudang Utama Dayeuhkolot']['jumlah_cakupan']);

        $this->assertEqualsWithDelta(15.0, $gudangByNama['Gudang Pendukung Bojongsoang']['radius_km'], 0.01);
        $this->assertTrue($gudangByNama['Gudang Pendukung Bojongsoang']['radius_bawaan']);

        // Verifikasi penandaan kecamatan tercakup vs belum tercakup
        $wilayahByKode = collect($res->json('wilayah'))->keyBy('kode_wilayah');
        $this->assertFalse($wilayahByKode['32.04.12']['belum_tercakup']);
        $this->assertFalse($wilayahByKode['32.04.13']['belum_tercakup']);
        $this->assertTrue($wilayahByKode['32.04.14']['belum_tercakup']);
        $this->assertSame(0, $wilayahByKode['32.04.14']['jumlah_gudang']);
    }

    public function test_beranda_menampilkan_kontrol_lapisan_gudang_dan_belum_tercakup(): void
    {
        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat', 'kode_induk' => null]);

        $res = $this->get('/');
        $res->assertOk()
            ->assertSee('id="peta-lapisan"', false)
            ->assertSee('id="toggle-gudang"', false)
            ->assertSee('id="toggle-belum-tercakup"', false)
            ->assertSee('ringkasan_cakupan', false);
    }
}
