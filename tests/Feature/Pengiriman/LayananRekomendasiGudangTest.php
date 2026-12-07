<?php

namespace Tests\Feature\Pengiriman;

use App\Models\CakupanGudang;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Wilayah;
use App\Services\LayananRekomendasiGudang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LayananRekomendasiGudangTest extends TestCase
{
    use RefreshDatabase;

    private LayananRekomendasiGudang $layanan;

    private Instansi $instansiUtama;

    private Instansi $instansiLain;

    private Wilayah $provinsi;

    private Wilayah $kabupaten;

    private Wilayah $kecamatan;

    private Wilayah $desa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->layanan = new LayananRekomendasiGudang;

        $this->provinsi = Wilayah::create([
            'kode' => '32',
            'nama' => 'Jawa Barat',
        ]);

        $this->kabupaten = Wilayah::create([
            'kode' => '32.04',
            'nama' => 'Kabupaten Bandung',
            'kode_induk' => '32',
        ]);

        $this->kecamatan = Wilayah::create([
            'kode' => '32.04.12',
            'nama' => 'Dayeuhkolot',
            'kode_induk' => '32.04',
        ]);

        $this->desa = Wilayah::create([
            'kode' => '32.04.12.2001',
            'nama' => 'Citeureup',
            'kode_induk' => '32.04.12',
        ]);

        $this->instansiUtama = Instansi::create([
            'nama' => 'Dinas Ketahanan Pangan',
            'alamat' => 'Jl. Raya Soreang No. 1',
            'latitude' => -7.0305,
            'longitude' => 107.5180,
        ]);

        $this->instansiLain = Instansi::create([
            'nama' => 'Bulog Cabang Bandung',
            'alamat' => 'Jl. Soekarno Hatta No. 10',
            'latitude' => -6.9450,
            'longitude' => 107.6100,
        ]);
    }

    public function test_resolusi_kode_kecamatan_mendukung_kecamatan_dan_desa(): void
    {
        $this->assertSame('32.04.12', $this->layanan->resolusiKodeKecamatan($this->kecamatan));
        $this->assertSame('32.04.12', $this->layanan->resolusiKodeKecamatan('32.04.12'));
        $this->assertSame('32.04.12', $this->layanan->resolusiKodeKecamatan($this->desa));
        $this->assertSame('32.04.12', $this->layanan->resolusiKodeKecamatan('32.04.12.2001'));

        $this->assertNull($this->layanan->resolusiKodeKecamatan($this->provinsi));
        $this->assertNull($this->layanan->resolusiKodeKecamatan($this->kabupaten));
        $this->assertNull($this->layanan->resolusiKodeKecamatan('99.99.99'));
        $this->assertNull($this->layanan->resolusiKodeKecamatan('   '));
    }

    public function test_kandidat_gudang_memprioritaskan_gudang_utama_di_atas_pendukung(): void
    {
        $gudangPendukung = Gudang::create([
            'nama' => 'Gudang A Pendukung',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Pendukung No. 1',
            'latitude' => -6.9800,
            'longitude' => 107.6200,
            'aktif' => true,
        ]);

        $gudangUtama = Gudang::create([
            'nama' => 'Gudang Z Utama',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Utama No. 2',
            'latitude' => -6.9850,
            'longitude' => 107.6250,
            'aktif' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangPendukung->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => false,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangUtama->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => true,
        ]);

        $kandidat = $this->layanan->ambilKandidatGudangCakupan($this->desa, $this->instansiUtama);

        $this->assertCount(2, $kandidat);
        $this->assertSame($gudangUtama->id, $kandidat[0]['gudang_id']);
        $this->assertTrue($kandidat[0]['is_utama']);
        $this->assertSame(LayananRekomendasiGudang::CAKUPAN_UTAMA, $kandidat[0]['status_cakupan']);

        $this->assertSame($gudangPendukung->id, $kandidat[1]['gudang_id']);
        $this->assertFalse($kandidat[1]['is_utama']);
        $this->assertSame(LayananRekomendasiGudang::CAKUPAN_PENDUKUNG, $kandidat[1]['status_cakupan']);
    }

    public function test_kandidat_gudang_mengabaikan_gudang_nonaktif_dan_memfilter_instansi(): void
    {
        $gudangAktifInstansiUtama = Gudang::create([
            'nama' => 'Gudang Aktif Instansi Utama',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Aktif No. 1',
            'latitude' => -6.9810,
            'longitude' => 107.6210,
            'aktif' => true,
        ]);

        $gudangNonaktif = Gudang::create([
            'nama' => 'Gudang Nonaktif',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Nonaktif No. 2',
            'latitude' => -6.9820,
            'longitude' => 107.6220,
            'aktif' => false,
        ]);

        $gudangInstansiLain = Gudang::create([
            'nama' => 'Gudang Instansi Lain',
            'instansi_id' => $this->instansiLain->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Instansi Lain No. 3',
            'latitude' => -6.9830,
            'longitude' => 107.6230,
            'aktif' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangAktifInstansiUtama->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => false,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangNonaktif->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangInstansiLain->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => false,
        ]);

        $kandidatInstansi = $this->layanan->ambilKandidatGudangCakupan($this->kecamatan->kode, $this->instansiUtama->id);

        $this->assertCount(1, $kandidatInstansi);
        $this->assertSame($gudangAktifInstansiUtama->id, $kandidatInstansi[0]['gudang_id']);

        $kandidatSemuaInstansi = $this->layanan->ambilKandidatGudangCakupan($this->kecamatan->kode);

        $this->assertCount(2, $kandidatSemuaInstansi);
        $this->assertEqualsCanonicalizing(
            [$gudangAktifInstansiUtama->id, $gudangInstansiLain->id],
            $kandidatSemuaInstansi->pluck('gudang_id')->all(),
        );
    }
}
