<?php

namespace Tests\Feature\Pengiriman;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Cadangan;
use App\Models\CakupanGudang;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\LayananRekomendasiGudang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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

    public function test_normalisasi_kebutuhan_menggabungkan_duplikat_dan_menolak_input_tidak_valid(): void
    {
        $dariDaftar = $this->layanan->normalisasiKebutuhan([
            ['komoditas_id' => 1, 'jumlah' => '100.25'],
            ['komoditas_id' => 2, 'jumlah_dibutuhkan' => 50],
            ['komoditas_id' => 1, 'jumlah_dikirim' => '19.750'],
        ]);

        $this->assertSame([
            1 => '120.000',
            2 => '50.000',
        ], $dariDaftar);

        $dariPeta = $this->layanan->normalisasiKebutuhan([
            3 => 12.5,
            4 => '7.125',
        ]);

        $this->assertSame([
            3 => '12.500',
            4 => '7.125',
        ], $dariPeta);

        try {
            $this->layanan->normalisasiKebutuhan([
                ['komoditas_id' => 1, 'jumlah' => 0],
            ]);
            $this->fail('Seharusnya menolak kebutuhan berjumlah nol.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('kebutuhan', $e->errors());
        }

        try {
            $this->layanan->normalisasiKebutuhan([
                ['komoditas_id' => 1, 'jumlah' => -5],
            ]);
            $this->fail('Seharusnya menolak kebutuhan bernilai negatif.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('kebutuhan', $e->errors());
        }
    }

    public function test_evaluasi_ketersediaan_stok_gudang_memperhitungkan_cadangan_aktif_dan_kekurangan(): void
    {
        $gudang = Gudang::create([
            'nama' => 'Gudang Evaluasi Stok',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Evaluasi No. 1',
            'latitude' => -6.9800,
            'longitude' => 107.6200,
            'aktif' => true,
        ]);

        $beras = Komoditas::create([
            'nama' => 'Beras Medium',
            'satuan' => 'kg',
        ]);

        $minyak = Komoditas::create([
            'nama' => 'Minyak Goreng',
            'satuan' => 'liter',
        ]);

        $stokBeras = Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '300.000',
            'is_contoh' => false,
        ]);

        $petugas = User::factory()->create([
            'role' => Role::BadanResmi->value,
            'status' => StatusAkun::Aktif->value,
            'instansi_id' => $this->instansiUtama->id,
        ]);

        $pengirimanAktif = Pengiriman::create([
            'no_resi' => 'RESI-UJI-001',
            'gudang_asal_id' => $gudang->id,
            'kode_wilayah_tujuan' => $this->kecamatan->kode,
            'petugas_id' => $petugas->id,
            'status' => Pengiriman::STATUS_DISETUJUI,
            'is_contoh' => false,
        ]);

        $pengirimanLain = Pengiriman::create([
            'no_resi' => 'RESI-UJI-002',
            'gudang_asal_id' => $gudang->id,
            'kode_wilayah_tujuan' => $this->kecamatan->kode,
            'petugas_id' => $petugas->id,
            'status' => Pengiriman::STATUS_DIBATALKAN,
            'is_contoh' => false,
        ]);

        Cadangan::create([
            'stok_id' => $stokBeras->id,
            'pengiriman_id' => $pengirimanAktif->id,
            'jumlah' => '120.500',
            'status' => Cadangan::STATUS_AKTIF,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        Cadangan::create([
            'stok_id' => $stokBeras->id,
            'pengiriman_id' => $pengirimanLain->id,
            'jumlah' => '50.000',
            'status' => Cadangan::STATUS_BATAL,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        Cadangan::create([
            'stok_id' => $stokBeras->id,
            'pengiriman_id' => $pengirimanLain->id,
            'jumlah' => '25.000',
            'status' => Cadangan::STATUS_SELESAI,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        $hasil = $this->layanan->evaluasiKetersediaanStokGudang($gudang, [
            ['komoditas_id' => $beras->id, 'jumlah' => '200.000'],
            ['komoditas_id' => $minyak->id, 'jumlah' => '40.000'],
        ]);

        $this->assertFalse($hasil['memenuhi_semua']);
        $this->assertSame(0, $hasil['jumlah_item_terpenuhi']);
        $this->assertSame(2, $hasil['total_item']);
        $this->assertSame('240.000', $hasil['total_dibutuhkan']);
        $this->assertSame('179.500', $hasil['total_terpenuhi']);
        $this->assertSame('60.500', $hasil['total_kekurangan']);
        $this->assertSame('179.500', $hasil['total_stok_tersedia']);

        $this->assertSame($beras->id, $hasil['rincian_komoditas'][0]['komoditas_id']);
        $this->assertSame('300.000', $hasil['rincian_komoditas'][0]['stok_fisik']);
        $this->assertSame('120.500', $hasil['rincian_komoditas'][0]['cadangan_aktif']);
        $this->assertSame('179.500', $hasil['rincian_komoditas'][0]['stok_tersedia']);
        $this->assertSame('20.500', $hasil['rincian_komoditas'][0]['kekurangan']);
        $this->assertFalse($hasil['rincian_komoditas'][0]['mencukupi']);

        $this->assertSame($minyak->id, $hasil['rincian_komoditas'][1]['komoditas_id']);
        $this->assertSame('0.000', $hasil['rincian_komoditas'][1]['stok_tersedia']);
        $this->assertSame('40.000', $hasil['rincian_komoditas'][1]['kekurangan']);
        $this->assertFalse($hasil['rincian_komoditas'][1]['mencukupi']);

        $hasilKecualikan = $this->layanan->evaluasiKetersediaanStokGudang(
            $gudang,
            [$beras->id => '200.000'],
            $pengirimanAktif->id,
        );

        $this->assertTrue($hasilKecualikan['memenuhi_semua']);
        $this->assertSame('0.000', $hasilKecualikan['rincian_komoditas'][0]['cadangan_aktif']);
        $this->assertSame('300.000', $hasilKecualikan['rincian_komoditas'][0]['stok_tersedia']);
        $this->assertSame('0.000', $hasilKecualikan['total_kekurangan']);
    }

    public function test_evaluasi_ketersediaan_stok_gudang_memenuhi_semua_item_dan_daftar_kosong(): void
    {
        $gudang = Gudang::create([
            'nama' => 'Gudang Stok Lengkap',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Lengkap No. 5',
            'latitude' => -6.9810,
            'longitude' => 107.6210,
            'aktif' => true,
        ]);

        $beras = Komoditas::create([
            'nama' => 'Beras Premium',
            'satuan' => 'kg',
        ]);

        Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '150.000',
            'is_contoh' => false,
        ]);

        $hasilPenuh = $this->layanan->evaluasiKetersediaanStokGudang($gudang, [
            $beras->id => '150.000',
        ]);

        $this->assertTrue($hasilPenuh['memenuhi_semua']);
        $this->assertSame(1, $hasilPenuh['jumlah_item_terpenuhi']);
        $this->assertSame('150.000', $hasilPenuh['total_terpenuhi']);
        $this->assertSame('0.000', $hasilPenuh['total_kekurangan']);

        $hasilKosong = $this->layanan->evaluasiKetersediaanStokGudang($gudang, []);

        $this->assertTrue($hasilKosong['memenuhi_semua']);
        $this->assertSame(0, $hasilKosong['total_item']);
        $this->assertSame([], $hasilKosong['rincian_komoditas']);
    }

    public function test_peringkat_kandidat_memprioritaskan_gudang_utama_saat_sama_sama_mencukupi(): void
    {
        $gudangPendukung = Gudang::create([
            'nama' => 'Gudang Pendukung Besar',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Pendukung Besar No. 1',
            'latitude' => -6.9810,
            'longitude' => 107.6210,
            'aktif' => true,
        ]);

        $gudangUtama = Gudang::create([
            'nama' => 'Gudang Utama Kecamatan',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Utama Kecamatan No. 2',
            'latitude' => -6.9820,
            'longitude' => 107.6220,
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

        $beras = Komoditas::create([
            'nama' => 'Beras Medium',
            'satuan' => 'kg',
        ]);

        Stok::create([
            'gudang_id' => $gudangPendukung->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '900.000',
            'is_contoh' => false,
        ]);

        Stok::create([
            'gudang_id' => $gudangUtama->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '150.000',
            'is_contoh' => false,
        ]);

        $peringkat = $this->layanan->peringkatKandidatCakupan(
            $this->desa,
            [$beras->id => '100.000'],
            $this->instansiUtama,
        );

        $this->assertCount(2, $peringkat);
        $this->assertSame($gudangUtama->id, $peringkat[0]['gudang_id']);
        $this->assertSame(1, $peringkat[0]['peringkat']);
        $this->assertTrue($peringkat[0]['memenuhi_semua']);
        $this->assertTrue($peringkat[0]['is_utama']);

        $this->assertSame($gudangPendukung->id, $peringkat[1]['gudang_id']);
        $this->assertSame(2, $peringkat[1]['peringkat']);
        $this->assertTrue($peringkat[1]['memenuhi_semua']);
        $this->assertFalse($peringkat[1]['is_utama']);
    }

    public function test_peringkat_kandidat_memilih_gudang_pendukung_jika_gudang_utama_kekurangan_stok(): void
    {
        $gudangUtama = Gudang::create([
            'nama' => 'Gudang Utama Tercadang',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Utama Tercadang No. 1',
            'latitude' => -6.9810,
            'longitude' => 107.6210,
            'aktif' => true,
        ]);

        $gudangPendukung = Gudang::create([
            'nama' => 'Gudang Pendukung Siap',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Pendukung Siap No. 2',
            'latitude' => -6.9820,
            'longitude' => 107.6220,
            'aktif' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangUtama->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangPendukung->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => false,
        ]);

        $beras = Komoditas::create([
            'nama' => 'Beras Medium',
            'satuan' => 'kg',
        ]);

        $stokUtama = Stok::create([
            'gudang_id' => $gudangUtama->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '150.000',
            'is_contoh' => false,
        ]);

        Stok::create([
            'gudang_id' => $gudangPendukung->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '120.000',
            'is_contoh' => false,
        ]);

        $petugas = User::factory()->create([
            'role' => Role::BadanResmi->value,
            'status' => StatusAkun::Aktif->value,
            'instansi_id' => $this->instansiUtama->id,
        ]);

        $pengiriman = Pengiriman::create([
            'no_resi' => 'RESI-RANK-001',
            'gudang_asal_id' => $gudangUtama->id,
            'kode_wilayah_tujuan' => $this->kecamatan->kode,
            'petugas_id' => $petugas->id,
            'status' => Pengiriman::STATUS_DISETUJUI,
            'is_contoh' => false,
        ]);

        Cadangan::create([
            'stok_id' => $stokUtama->id,
            'pengiriman_id' => $pengiriman->id,
            'jumlah' => '100.000',
            'status' => Cadangan::STATUS_AKTIF,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        $terbaik = $this->layanan->pilihGudangTerbaikCakupan(
            $this->kecamatan,
            [['komoditas_id' => $beras->id, 'jumlah' => '100.000']],
            $this->instansiUtama,
        );

        $this->assertNotNull($terbaik);
        $this->assertSame($gudangPendukung->id, $terbaik['gudang_id']);
        $this->assertSame(1, $terbaik['peringkat']);
        $this->assertTrue($terbaik['memenuhi_semua']);
        $this->assertSame('120.000', $terbaik['total_stok_tersedia']);
    }

    public function test_peringkat_kandidat_mengurutkan_pemenuhan_parsial_dan_mengembalikan_null_tanpa_cakupan(): void
    {
        $gudangParsialSedikit = Gudang::create([
            'nama' => 'Gudang Parsial A',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Parsial A',
            'latitude' => -6.9810,
            'longitude' => 107.6210,
            'aktif' => true,
        ]);

        $gudangParsialSatuItem = Gudang::create([
            'nama' => 'Gudang Parsial B',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Parsial B',
            'latitude' => -6.9820,
            'longitude' => 107.6220,
            'aktif' => true,
        ]);

        $gudangParsialLebihBanyak = Gudang::create([
            'nama' => 'Gudang Parsial C',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Parsial C',
            'latitude' => -6.9830,
            'longitude' => 107.6230,
            'aktif' => true,
        ]);

        foreach ([$gudangParsialSedikit, $gudangParsialSatuItem, $gudangParsialLebihBanyak] as $gudang) {
            CakupanGudang::create([
                'gudang_id' => $gudang->id,
                'kode_kecamatan' => $this->kecamatan->kode,
                'is_utama' => false,
            ]);
        }

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);
        $minyak = Komoditas::create(['nama' => 'Minyak Goreng', 'satuan' => 'liter']);

        Stok::create([
            'gudang_id' => $gudangParsialSedikit->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '40.000',
            'is_contoh' => false,
        ]);

        Stok::create([
            'gudang_id' => $gudangParsialSatuItem->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '100.000',
            'is_contoh' => false,
        ]);
        Stok::create([
            'gudang_id' => $gudangParsialSatuItem->id,
            'komoditas_id' => $minyak->id,
            'jumlah_fisik_layak' => '10.000',
            'is_contoh' => false,
        ]);

        Stok::create([
            'gudang_id' => $gudangParsialLebihBanyak->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '100.000',
            'is_contoh' => false,
        ]);
        Stok::create([
            'gudang_id' => $gudangParsialLebihBanyak->id,
            'komoditas_id' => $minyak->id,
            'jumlah_fisik_layak' => '35.000',
            'is_contoh' => false,
        ]);

        $peringkat = $this->layanan->peringkatKandidatCakupan(
            $this->kecamatan->kode,
            [$beras->id => '100.000', $minyak->id => '50.000'],
            $this->instansiUtama->id,
        );

        $this->assertSame(
            [$gudangParsialLebihBanyak->id, $gudangParsialSatuItem->id, $gudangParsialSedikit->id],
            $peringkat->pluck('gudang_id')->all(),
        );
        $this->assertSame([1, 2, 3], $peringkat->pluck('peringkat')->all());

        $kecamatanTanpaCakupan = Wilayah::create([
            'kode' => '32.04.13',
            'nama' => 'Bojongsoang',
            'kode_induk' => '32.04',
        ]);

        $this->assertNull(
            $this->layanan->pilihGudangTerbaikCakupan(
                $kecamatanTanpaCakupan,
                [$beras->id => '10.000'],
                $this->instansiUtama,
            )
        );
    }

    public function test_rekomendasikan_gudang_mengembalikan_status_cakupan_utama_dan_pendukung(): void
    {
        $gudangUtama = Gudang::create([
            'nama' => 'Gudang Utama Dayeuhkolot',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Utama No. 1',
            'latitude' => -6.9810,
            'longitude' => 107.6210,
            'aktif' => true,
        ]);

        $gudangPendukung = Gudang::create([
            'nama' => 'Gudang Pendukung Dayeuhkolot',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Pendukung No. 2',
            'latitude' => -6.9820,
            'longitude' => 107.6220,
            'aktif' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangUtama->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangPendukung->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => false,
        ]);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);

        Stok::create([
            'gudang_id' => $gudangUtama->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '120.000',
            'is_contoh' => false,
        ]);

        Stok::create([
            'gudang_id' => $gudangPendukung->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '300.000',
            'is_contoh' => false,
        ]);

        $hasilUtama = $this->layanan->rekomendasikanGudang(
            $this->desa,
            [$beras->id => '100.000'],
            $this->instansiUtama,
        );

        $this->assertSame('32.04.12', $hasilUtama['kode_kecamatan']);
        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_CAKUPAN_UTAMA, $hasilUtama['status_rekomendasi']);
        $this->assertFalse($hasilUtama['menggunakan_fallback']);
        $this->assertSame($gudangUtama->id, $hasilUtama['gudang_rekomendasi']['gudang_id']);
        $this->assertCount(2, $hasilUtama['daftar_kandidat']);

        $hasilPendukung = $this->layanan->rekomendasikanGudang(
            $this->desa,
            [$beras->id => '200.000'],
            $this->instansiUtama,
        );

        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_CAKUPAN_PENDUKUNG, $hasilPendukung['status_rekomendasi']);
        $this->assertFalse($hasilPendukung['menggunakan_fallback']);
        $this->assertSame($gudangPendukung->id, $hasilPendukung['gudang_rekomendasi']['gudang_id']);
    }

    public function test_rekomendasikan_gudang_fallback_memprioritaskan_kabupaten_sama_saat_cakupan_kurang(): void
    {
        $kecamatanLainSatuKab = Wilayah::create([
            'kode' => '32.04.13',
            'nama' => 'Bojongsoang',
            'kode_induk' => '32.04',
        ]);

        $kotaBandung = Wilayah::create([
            'kode' => '32.73',
            'nama' => 'Kota Bandung',
            'kode_induk' => '32',
        ]);

        $kecamatanKotaBandung = Wilayah::create([
            'kode' => '32.73.01',
            'nama' => 'Sukasari',
            'kode_induk' => $kotaBandung->kode,
        ]);

        $gudangCakupanKurang = Gudang::create([
            'nama' => 'Gudang Cakupan Kurang',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Cakupan No. 1',
            'latitude' => -6.9810,
            'longitude' => 107.6210,
            'aktif' => true,
        ]);

        $gudangFallbackLuarKab = Gudang::create([
            'nama' => 'Gudang Fallback Luar Kabupaten',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $kecamatanKotaBandung->kode,
            'alamat' => 'Jl. Sukasari No. 10',
            'latitude' => -6.8700,
            'longitude' => 107.5850,
            'aktif' => true,
        ]);

        $gudangFallbackSatuKab = Gudang::create([
            'nama' => 'Gudang Fallback Satu Kabupaten',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $kecamatanLainSatuKab->kode,
            'alamat' => 'Jl. Bojongsoang No. 5',
            'latitude' => -6.9800,
            'longitude' => 107.6500,
            'aktif' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangCakupanKurang->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => true,
        ]);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);

        Stok::create([
            'gudang_id' => $gudangCakupanKurang->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '40.000',
            'is_contoh' => false,
        ]);

        Stok::create([
            'gudang_id' => $gudangFallbackLuarKab->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '500.000',
            'is_contoh' => false,
        ]);

        Stok::create([
            'gudang_id' => $gudangFallbackSatuKab->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '150.000',
            'is_contoh' => false,
        ]);

        $hasil = $this->layanan->rekomendasikanGudang(
            $this->kecamatan,
            [$beras->id => '100.000'],
            $this->instansiUtama,
        );

        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_FALLBACK_INSTANSI, $hasil['status_rekomendasi']);
        $this->assertTrue($hasil['menggunakan_fallback']);
        $this->assertSame($gudangFallbackSatuKab->id, $hasil['gudang_rekomendasi']['gudang_id']);
        $this->assertSame(LayananRekomendasiGudang::CAKUPAN_LUAR, $hasil['gudang_rekomendasi']['status_cakupan']);
        $this->assertSame(
            [$gudangFallbackSatuKab->id, $gudangFallbackLuarKab->id, $gudangCakupanKurang->id],
            $hasil['daftar_kandidat']->pluck('gudang_id')->all(),
        );
    }

    public function test_rekomendasikan_gudang_parsial_dan_opsi_tanpa_fallback(): void
    {
        $gudangCakupan = Gudang::create([
            'nama' => 'Gudang Cakupan Parsial',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Parsial No. 1',
            'latitude' => -6.9810,
            'longitude' => 107.6210,
            'aktif' => true,
        ]);

        $gudangLuar = Gudang::create([
            'nama' => 'Gudang Luar Parsial',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Luar No. 2',
            'latitude' => -6.9820,
            'longitude' => 107.6220,
            'aktif' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangCakupan->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => true,
        ]);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);

        Stok::create([
            'gudang_id' => $gudangCakupan->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '30.000',
            'is_contoh' => false,
        ]);

        Stok::create([
            'gudang_id' => $gudangLuar->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '60.000',
            'is_contoh' => false,
        ]);

        $hasilParsial = $this->layanan->rekomendasikanGudang(
            $this->kecamatan,
            [$beras->id => '100.000'],
            $this->instansiUtama,
        );

        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_PARSIAL, $hasilParsial['status_rekomendasi']);
        $this->assertFalse($hasilParsial['menggunakan_fallback']);
        $this->assertSame($gudangCakupan->id, $hasilParsial['gudang_rekomendasi']['gudang_id']);
        $this->assertCount(2, $hasilParsial['daftar_kandidat']);

        $tanpaFallback = $this->layanan->rekomendasikanGudang(
            $this->kecamatan,
            [$beras->id => '100.000'],
            $this->instansiUtama,
            sertakanFallbackInstansi: false,
        );

        $this->assertCount(1, $tanpaFallback['daftar_kandidat']);
        $this->assertSame($gudangCakupan->id, $tanpaFallback['gudang_rekomendasi']['gudang_id']);
    }

    public function test_rekomendasikan_gudang_tidak_tersedia_untuk_wilayah_invalid_atau_tanpa_gudang(): void
    {
        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);

        $hasilWilayahInvalid = $this->layanan->rekomendasikanGudang(
            $this->kabupaten,
            [$beras->id => '10.000'],
            $this->instansiUtama,
        );

        $this->assertNull($hasilWilayahInvalid['kode_kecamatan']);
        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_TIDAK_TERSEDIA, $hasilWilayahInvalid['status_rekomendasi']);
        $this->assertNull($hasilWilayahInvalid['gudang_rekomendasi']);
        $this->assertCount(0, $hasilWilayahInvalid['daftar_kandidat']);

        $hasilTanpaGudang = $this->layanan->rekomendasikanGudang(
            $this->kecamatan,
            [$beras->id => '10.000'],
            $this->instansiUtama,
        );

        $this->assertSame('32.04.12', $hasilTanpaGudang['kode_kecamatan']);
        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_TIDAK_TERSEDIA, $hasilTanpaGudang['status_rekomendasi']);
        $this->assertNull($hasilTanpaGudang['gudang_rekomendasi']);
    }

    public function test_rekomendasikan_untuk_laporan_membaca_wilayah_dan_detail_kebutuhan(): void
    {
        $gudangUtama = Gudang::create([
            'nama' => 'Gudang Utama Laporan',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Utama Laporan No. 1',
            'latitude' => -6.9810,
            'longitude' => 107.6210,
            'aktif' => true,
        ]);

        $gudangPendukung = Gudang::create([
            'nama' => 'Gudang Pendukung Laporan',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Pendukung Laporan No. 2',
            'latitude' => -6.9820,
            'longitude' => 107.6220,
            'aktif' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangUtama->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangPendukung->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => false,
        ]);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);
        $minyak = Komoditas::create(['nama' => 'Minyak Goreng', 'satuan' => 'liter']);

        Stok::create([
            'gudang_id' => $gudangUtama->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '250.000',
            'is_contoh' => false,
        ]);
        Stok::create([
            'gudang_id' => $gudangUtama->id,
            'komoditas_id' => $minyak->id,
            'jumlah_fisik_layak' => '15.000',
            'is_contoh' => false,
        ]);

        Stok::create([
            'gudang_id' => $gudangPendukung->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '200.000',
            'is_contoh' => false,
        ]);
        Stok::create([
            'gudang_id' => $gudangPendukung->id,
            'komoditas_id' => $minyak->id,
            'jumlah_fisik_layak' => '60.000',
            'is_contoh' => false,
        ]);

        $pelapor = User::factory()->create([
            'role' => Role::KepalaWilayah->value,
            'status' => StatusAkun::Aktif->value,
            'kode_wilayah' => $this->desa->kode,
        ]);

        $laporan = Laporan::create([
            'kode_laporan' => 'LAP-UJI-2026-001',
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => $this->desa->kode,
            'jenis' => 'KEBUTUHAN_PANGAN',
            'deskripsi' => 'Kebutuhan bantuan pangan pascabanjir.',
            'urgensi' => 'TINGGI',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        DB::table('detail_laporan')->insert([
            [
                'laporan_id' => $laporan->id,
                'komoditas_id' => $beras->id,
                'jumlah_dibutuhkan' => '150.000',
                'stok_dilaporkan' => '10.000',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'laporan_id' => $laporan->id,
                'komoditas_id' => $minyak->id,
                'jumlah_dibutuhkan' => '40.000',
                'stok_dilaporkan' => '5.000',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $hasil = $this->layanan->rekomendasikanUntukLaporan($laporan->id, $this->instansiUtama);

        $this->assertSame($laporan->id, $hasil['laporan_id']);
        $this->assertSame('LAP-UJI-2026-001', $hasil['kode_laporan']);
        $this->assertSame('32.04.12', $hasil['kode_kecamatan']);
        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_CAKUPAN_PENDUKUNG, $hasil['status_rekomendasi']);
        $this->assertFalse($hasil['menggunakan_fallback']);
        $this->assertSame($gudangPendukung->id, $hasil['gudang_rekomendasi']['gudang_id']);
        $this->assertTrue($hasil['gudang_rekomendasi']['memenuhi_semua']);
        $this->assertSame('190.000', $hasil['gudang_rekomendasi']['total_dibutuhkan']);
    }

    public function test_rekomendasikan_untuk_laporan_tanpa_detail_tetap_memprioritaskan_gudang_utama(): void
    {
        $gudangPendukung = Gudang::create([
            'nama' => 'Gudang Pendukung Kosong Detail',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Pendukung No. 1',
            'latitude' => -6.9810,
            'longitude' => 107.6210,
            'aktif' => true,
        ]);

        $gudangUtama = Gudang::create([
            'nama' => 'Gudang Utama Kosong Detail',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Utama No. 2',
            'latitude' => -6.9820,
            'longitude' => 107.6220,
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

        $pelapor = User::factory()->create([
            'role' => Role::KepalaWilayah->value,
            'status' => StatusAkun::Aktif->value,
            'kode_wilayah' => $this->kecamatan->kode,
        ]);

        $laporan = Laporan::create([
            'kode_laporan' => 'LAP-UJI-2026-002',
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'jenis' => 'KEBUTUHAN_PANGAN',
            'deskripsi' => 'Laporan awal tanpa rincian komoditas.',
            'urgensi' => 'SEDANG',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        $hasil = $this->layanan->rekomendasikanUntukLaporan($laporan, $this->instansiUtama);

        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_CAKUPAN_UTAMA, $hasil['status_rekomendasi']);
        $this->assertSame($gudangUtama->id, $hasil['gudang_rekomendasi']['gudang_id']);
        $this->assertSame(0, $hasil['gudang_rekomendasi']['total_item']);
    }

    public function test_rekomendasikan_untuk_pengguna_membatasi_gudang_sesuai_peran_dan_instansi(): void
    {
        $gudangInstansiLainUtama = Gudang::create([
            'nama' => 'Gudang Utama Instansi Lain',
            'instansi_id' => $this->instansiLain->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Instansi Lain No. 1',
            'latitude' => -6.9810,
            'longitude' => 107.6210,
            'aktif' => true,
        ]);

        $gudangInstansiUtamaPendukung = Gudang::create([
            'nama' => 'Gudang Pendukung Instansi Utama',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Instansi Utama No. 2',
            'latitude' => -6.9820,
            'longitude' => 107.6220,
            'aktif' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangInstansiLainUtama->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangInstansiUtamaPendukung->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => false,
        ]);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);

        Stok::create([
            'gudang_id' => $gudangInstansiLainUtama->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '500.000',
            'is_contoh' => false,
        ]);

        Stok::create([
            'gudang_id' => $gudangInstansiUtamaPendukung->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '200.000',
            'is_contoh' => false,
        ]);

        $pengelolaInstansiUtama = User::factory()->create([
            'role' => Role::BadanResmi->value,
            'status' => StatusAkun::Aktif->value,
            'instansi_id' => $this->instansiUtama->id,
        ]);
        $pengelolaInstansiUtama->forceFill(['jabatan' => User::JABATAN_PENGELOLA])->save();

        $hasilPengelola = $this->layanan->rekomendasikanUntukPengguna(
            $pengelolaInstansiUtama,
            $this->kecamatan,
            [$beras->id => '100.000'],
        );

        $this->assertCount(1, $hasilPengelola['daftar_kandidat']);
        $this->assertSame($gudangInstansiUtamaPendukung->id, $hasilPengelola['gudang_rekomendasi']['gudang_id']);
        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_CAKUPAN_PENDUKUNG, $hasilPengelola['status_rekomendasi']);

        $superadmin = User::factory()->create([
            'role' => Role::Superadmin->value,
            'status' => StatusAkun::Aktif->value,
        ]);

        $hasilSuperadmin = $this->layanan->rekomendasikanUntukPengguna(
            $superadmin,
            $this->kecamatan,
            [$beras->id => '100.000'],
        );

        $this->assertCount(2, $hasilSuperadmin['daftar_kandidat']);
        $this->assertSame($gudangInstansiLainUtama->id, $hasilSuperadmin['gudang_rekomendasi']['gudang_id']);
        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_CAKUPAN_UTAMA, $hasilSuperadmin['status_rekomendasi']);

        $kepalaWilayah = User::factory()->create([
            'role' => Role::KepalaWilayah->value,
            'status' => StatusAkun::Aktif->value,
            'kode_wilayah' => $this->kecamatan->kode,
        ]);

        $hasilKepalaWilayah = $this->layanan->rekomendasikanUntukPengguna(
            $kepalaWilayah,
            $this->kecamatan,
            [$beras->id => '100.000'],
        );

        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_TIDAK_TERSEDIA, $hasilKepalaWilayah['status_rekomendasi']);
        $this->assertNull($hasilKepalaWilayah['gudang_rekomendasi']);
        $this->assertCount(0, $hasilKepalaWilayah['daftar_kandidat']);

        $badanResmiTanpaInstansi = User::factory()->create([
            'role' => Role::BadanResmi->value,
            'status' => StatusAkun::Aktif->value,
            'instansi_id' => null,
        ]);

        $hasilTanpaInstansi = $this->layanan->rekomendasikanUntukPengguna(
            $badanResmiTanpaInstansi,
            $this->kecamatan,
            [$beras->id => '100.000'],
        );

        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_TIDAK_TERSEDIA, $hasilTanpaInstansi['status_rekomendasi']);
        $this->assertNull($hasilTanpaInstansi['gudang_rekomendasi']);
    }

    public function test_rekomendasikan_laporan_untuk_pengguna_menghubungkan_laporan_dan_instansi(): void
    {
        $gudangInstansiUtama = Gudang::create([
            'nama' => 'Gudang Instansi Utama Terpilih',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Utama No. 1',
            'latitude' => -6.9810,
            'longitude' => 107.6210,
            'aktif' => true,
        ]);

        $gudangInstansiLain = Gudang::create([
            'nama' => 'Gudang Instansi Lain Terisolasi',
            'instansi_id' => $this->instansiLain->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Lain No. 2',
            'latitude' => -6.9820,
            'longitude' => 107.6220,
            'aktif' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangInstansiLain->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => true,
        ]);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);

        Stok::create([
            'gudang_id' => $gudangInstansiUtama->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '180.000',
            'is_contoh' => false,
        ]);

        Stok::create([
            'gudang_id' => $gudangInstansiLain->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '500.000',
            'is_contoh' => false,
        ]);

        $pelapor = User::factory()->create([
            'role' => Role::KepalaWilayah->value,
            'status' => StatusAkun::Aktif->value,
            'kode_wilayah' => $this->desa->kode,
        ]);

        $pengelola = User::factory()->create([
            'role' => Role::BadanResmi->value,
            'status' => StatusAkun::Aktif->value,
            'instansi_id' => $this->instansiUtama->id,
        ]);
        $pengelola->forceFill(['jabatan' => User::JABATAN_PENGELOLA])->save();

        $laporan = Laporan::create([
            'kode_laporan' => 'LAP-UJI-2026-003',
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => $this->desa->kode,
            'jenis' => 'KEBUTUHAN_PANGAN',
            'deskripsi' => 'Kebutuhan beras warga desa.',
            'urgensi' => 'TINGGI',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        DB::table('detail_laporan')->insert([
            'laporan_id' => $laporan->id,
            'komoditas_id' => $beras->id,
            'jumlah_dibutuhkan' => '120.000',
            'stok_dilaporkan' => '0.000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $hasil = $this->layanan->rekomendasikanLaporanUntukPengguna($pengelola, $laporan);

        $this->assertSame($laporan->id, $hasil['laporan_id']);
        $this->assertSame('LAP-UJI-2026-003', $hasil['kode_laporan']);
        $this->assertSame(LayananRekomendasiGudang::STATUS_REKOMENDASI_FALLBACK_INSTANSI, $hasil['status_rekomendasi']);
        $this->assertTrue($hasil['menggunakan_fallback']);
        $this->assertSame($gudangInstansiUtama->id, $hasil['gudang_rekomendasi']['gudang_id']);
        $this->assertCount(1, $hasil['daftar_kandidat']);
    }

    public function test_rekomendasi_mengabaikan_instansi_nonaktif_dan_menyertakan_nama_instansi(): void
    {
        $instansiNonaktif = Instansi::create([
            'nama' => 'Instansi Nonaktif Uji',
            'alamat' => 'Jl. Nonaktif No. 99',
            'latitude' => -6.9900,
            'longitude' => 107.6300,
        ]);
        $instansiNonaktif->forceFill(['aktif' => false])->save();

        $gudangInstansiNonaktif = Gudang::create([
            'nama' => 'Gudang Milik Instansi Nonaktif',
            'instansi_id' => $instansiNonaktif->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Nonaktif No. 1',
            'latitude' => -6.9810,
            'longitude' => 107.6210,
            'aktif' => true,
        ]);

        $gudangInstansiAktif = Gudang::create([
            'nama' => 'Gudang Milik Instansi Aktif',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Aktif No. 2',
            'latitude' => -6.9820,
            'longitude' => 107.6220,
            'aktif' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangInstansiNonaktif->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => true,
        ]);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);

        Stok::create([
            'gudang_id' => $gudangInstansiNonaktif->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '900.000',
            'is_contoh' => false,
        ]);

        Stok::create([
            'gudang_id' => $gudangInstansiAktif->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => '150.000',
            'is_contoh' => false,
        ]);

        $hasil = $this->layanan->rekomendasikanGudang(
            $this->kecamatan,
            [$beras->id => '100.000'],
        );

        $this->assertCount(1, $hasil['daftar_kandidat']);
        $this->assertSame($gudangInstansiAktif->id, $hasil['gudang_rekomendasi']['gudang_id']);
        $this->assertSame('Dinas Ketahanan Pangan', $hasil['gudang_rekomendasi']['nama_instansi']);
    }
}
