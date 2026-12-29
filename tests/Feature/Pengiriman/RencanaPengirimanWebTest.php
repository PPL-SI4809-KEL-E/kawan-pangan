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
use Tests\TestCase;

class RencanaPengirimanWebTest extends TestCase
{
    use RefreshDatabase;

    private Instansi $instansi;

    private Gudang $gudang;

    private Wilayah $kecamatan;

    private Wilayah $desa;

    private User $pengelola;

    private User $petugas;

    private User $pelapor;

    private Komoditas $beras;

    private Laporan $laporanTerverifikasi;

    protected function setUp(): void
    {
        parent::setUp();

        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat']);
        Wilayah::create(['kode' => '32.04', 'nama' => 'Kabupaten Bandung', 'kode_induk' => '32']);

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

        $this->instansi = Instansi::create([
            'nama' => 'Dinas Ketahanan Pangan',
            'alamat' => 'Jl. Raya Soreang No. 1',
            'latitude' => -7.0305,
            'longitude' => 107.5180,
        ]);

        $this->gudang = Gudang::create([
            'nama' => 'Gudang Logistik Dayeuhkolot',
            'instansi_id' => $this->instansi->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Raya Dayeuhkolot No. 5',
            'latitude' => -6.9881,
            'longitude' => 107.6263,
            'aktif' => true,
        ]);

        $this->pengelola = User::factory()->create([
            'role' => Role::BadanResmi->value,
            'status' => StatusAkun::Aktif->value,
            'instansi_id' => $this->instansi->id,
        ]);
        $this->pengelola->forceFill(['jabatan' => User::JABATAN_PENGELOLA])->save();

        $this->petugas = User::factory()->create([
            'role' => Role::BadanResmi->value,
            'status' => StatusAkun::Aktif->value,
            'instansi_id' => $this->instansi->id,
        ]);
        $this->petugas->forceFill(['jabatan' => User::JABATAN_PETUGAS])->save();

        $this->pelapor = User::factory()->create([
            'role' => Role::KepalaWilayah->value,
            'status' => StatusAkun::Aktif->value,
            'kode_wilayah' => $this->desa->kode,
        ]);

        $this->beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);

        Stok::create([
            'gudang_id' => $this->gudang->id,
            'komoditas_id' => $this->beras->id,
            'jumlah_fisik_layak' => '300.000',
            'is_contoh' => false,
        ]);

        $this->laporanTerverifikasi = Laporan::create([
            'kode_laporan' => 'LAP-WEB-001',
            'pelapor_id' => $this->pelapor->id,
            'kode_wilayah' => $this->desa->kode,
            'jenis' => 'KEBUTUHAN_PANGAN',
            'deskripsi' => 'Kebutuhan pangan warga desa.',
            'urgensi' => 'TINGGI',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now()->subHours(2),
            'diverifikasi_pada' => now()->subHour(),
            'is_contoh' => false,
        ]);
    }

    public function test_pengelola_instansi_dapat_membuka_halaman_dan_menyimpan_rencana_pengiriman(): void
    {
        $this->actingAs($this->pengelola)
            ->get(route('panel.instansi.pengiriman.index'))
            ->assertOk()
            ->assertSee('Daftar pengiriman')
            ->assertSee('Buat rencana pengiriman');

        $this->actingAs($this->pengelola)
            ->get(route('panel.instansi.pengiriman.create', ['laporan' => $this->laporanTerverifikasi->id]))
            ->assertOk()
            ->assertSee('Buat rencana pengiriman')
            ->assertSee('LAP-WEB-001');

        $respons = $this->actingAs($this->pengelola)->post(route('panel.instansi.pengiriman.store'), [
            'laporan_id' => $this->laporanTerverifikasi->id,
            'gudang_asal_id' => $this->gudang->id,
            'petugas_id' => $this->petugas->id,
            'jadwal_berangkat' => '2026-12-20T08:00',
            'estimasi_tiba' => '2026-12-20T14:00',
            'detail' => [
                ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '125.5'],
            ],
        ]);

        $respons->assertRedirect(route('panel.instansi.pengiriman.index'));
        $respons->assertSessionHas('sukses');

        $pengiriman = Pengiriman::first();
        $this->assertNotNull($pengiriman);
        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $pengiriman->status);
        $this->assertDatabaseHas('detail_pengiriman', [
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $this->beras->id,
            'jumlah_dikirim' => '125.500',
        ]);
    }

    public function test_petugas_lapangan_boleh_melihat_daftar_tetapi_ditolak_membuat_rencana(): void
    {
        $this->actingAs($this->petugas)
            ->get(route('panel.instansi.pengiriman.index'))
            ->assertOk()
            ->assertSee('Daftar pengiriman')
            ->assertDontSee('Buat rencana pengiriman');

        $this->actingAs($this->petugas)
            ->get(route('panel.instansi.pengiriman.create'))
            ->assertForbidden();

        $this->actingAs($this->petugas)
            ->post(route('panel.instansi.pengiriman.store'), [
                'laporan_id' => $this->laporanTerverifikasi->id,
                'gudang_asal_id' => $this->gudang->id,
                'petugas_id' => $this->petugas->id,
                'jadwal_berangkat' => '2026-12-20T08:00',
                'detail' => [
                    ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '50'],
                ],
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('pengiriman', 0);
    }

    public function test_endpoint_rekomendasi_json_mengembalikan_gudang_utama_instansi_dan_menolak_petugas(): void
    {
        CakupanGudang::create([
            'gudang_id' => $this->gudang->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => true,
        ]);

        DB::table('detail_laporan')->insert([
            'laporan_id' => $this->laporanTerverifikasi->id,
            'komoditas_id' => $this->beras->id,
            'jumlah_dibutuhkan' => '100.000',
            'stok_dilaporkan' => '0.000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->pengelola)
            ->getJson(route('panel.instansi.pengiriman.rekomendasi', $this->laporanTerverifikasi))
            ->assertOk()
            ->assertJsonPath('laporan_id', $this->laporanTerverifikasi->id)
            ->assertJsonPath('kode_laporan', 'LAP-WEB-001')
            ->assertJsonPath('kode_kecamatan', '32.04.12')
            ->assertJsonPath('status_rekomendasi', LayananRekomendasiGudang::STATUS_REKOMENDASI_CAKUPAN_UTAMA)
            ->assertJsonPath('menggunakan_fallback', false)
            ->assertJsonPath('gudang_rekomendasi.gudang_id', $this->gudang->id)
            ->assertJsonPath('kebutuhan_laporan.0.komoditas_id', $this->beras->id)
            ->assertJsonPath('kebutuhan_laporan.0.jumlah_dikirim', '100.000');

        $this->actingAs($this->petugas)
            ->getJson(route('panel.instansi.pengiriman.rekomendasi', $this->laporanTerverifikasi))
            ->assertForbidden();
    }

    public function test_superadmin_dapat_mengakses_dan_menyimpan_rencana_pengiriman_di_panel_admin(): void
    {
        $superadmin = User::factory()->create([
            'role' => Role::Superadmin->value,
            'status' => StatusAkun::Aktif->value,
        ]);

        $this->actingAs($superadmin)
            ->get(route('admin.pengiriman.index'))
            ->assertOk()
            ->assertSee('Daftar pengiriman')
            ->assertSee('Buat rencana pengiriman');

        $this->actingAs($superadmin)
            ->get(route('admin.pengiriman.create'))
            ->assertOk()
            ->assertSee('LAP-WEB-001');

        $respons = $this->actingAs($superadmin)->post(route('admin.pengiriman.store'), [
            'laporan_id' => $this->laporanTerverifikasi->id,
            'gudang_asal_id' => $this->gudang->id,
            'petugas_id' => $this->petugas->id,
            'jadwal_berangkat' => '2026-12-21T09:00',
            'detail' => [
                ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '80'],
            ],
        ]);

        $respons->assertRedirect(route('admin.pengiriman.index'));
        $respons->assertSessionHas('sukses');

        $this->assertDatabaseHas('pengiriman', [
            'laporan_id' => $this->laporanTerverifikasi->id,
            'gudang_asal_id' => $this->gudang->id,
            'pembuat_id' => $superadmin->id,
            'petugas_id' => $this->petugas->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
        ]);
    }

    public function test_form_rencana_pengiriman_menolak_komoditas_duplikat_jumlah_nol_dan_estimasi_mundur(): void
    {
        $respons = $this->actingAs($this->pengelola)->post(route('panel.instansi.pengiriman.store'), [
            'laporan_id' => $this->laporanTerverifikasi->id,
            'gudang_asal_id' => $this->gudang->id,
            'petugas_id' => $this->petugas->id,
            'jadwal_berangkat' => '2026-12-21T12:00',
            'estimasi_tiba' => '2026-12-21T08:00',
            'detail' => [
                ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '50'],
                ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '0'],
            ],
        ]);

        $respons->assertSessionHasErrors([
            'estimasi_tiba',
            'detail.0.komoditas_id',
            'detail.1.komoditas_id',
            'detail.1.jumlah_dikirim',
        ]);

        $this->assertDatabaseCount('pengiriman', 0);
        $this->assertDatabaseCount('detail_pengiriman', 0);
    }

    public function test_pengelola_instansi_ditolak_membuat_rencana_menggunakan_gudang_instansi_lain(): void
    {
        $instansiLain = Instansi::create([
            'nama' => 'Bulog Cabang Bandung',
            'alamat' => 'Jl. Soekarno Hatta No. 10',
            'latitude' => -6.9450,
            'longitude' => 107.6100,
        ]);

        $gudangLain = Gudang::create([
            'nama' => 'Gudang Instansi Lain',
            'instansi_id' => $instansiLain->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Instansi Lain No. 2',
            'latitude' => -6.9850,
            'longitude' => 107.6250,
            'aktif' => true,
        ]);

        $petugasLain = User::factory()->create([
            'role' => Role::BadanResmi->value,
            'status' => StatusAkun::Aktif->value,
            'instansi_id' => $instansiLain->id,
        ]);
        $petugasLain->forceFill(['jabatan' => User::JABATAN_PETUGAS])->save();

        $respons = $this->actingAs($this->pengelola)->post(route('panel.instansi.pengiriman.store'), [
            'laporan_id' => $this->laporanTerverifikasi->id,
            'gudang_asal_id' => $gudangLain->id,
            'petugas_id' => $petugasLain->id,
            'jadwal_berangkat' => '2026-12-21T09:00',
            'detail' => [
                ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '50'],
            ],
        ]);

        $respons->assertSessionHasErrors('gudang_asal_id');
        $this->assertDatabaseCount('pengiriman', 0);
    }

    public function test_tamu_dan_kepala_wilayah_ditolak_mengakses_rute_rencana_pengiriman(): void
    {
        $this->get(route('panel.instansi.pengiriman.index'))
            ->assertRedirect(route('login'));

        $this->get(route('panel.instansi.pengiriman.create'))
            ->assertRedirect(route('login'));

        $this->post(route('panel.instansi.pengiriman.store'), [])
            ->assertRedirect(route('login'));

        $this->getJson(route('panel.instansi.pengiriman.rekomendasi', $this->laporanTerverifikasi))
            ->assertUnauthorized();

        $this->actingAs($this->pelapor)
            ->get(route('panel.instansi.pengiriman.index'))
            ->assertForbidden();

        $this->actingAs($this->pelapor)
            ->get(route('panel.instansi.pengiriman.create'))
            ->assertForbidden();

        $this->actingAs($this->pelapor)
            ->post(route('panel.instansi.pengiriman.store'), [])
            ->assertForbidden();

        $this->actingAs($this->pelapor)
            ->getJson(route('panel.instansi.pengiriman.rekomendasi', $this->laporanTerverifikasi))
            ->assertForbidden();

        $this->actingAs($this->pelapor)
            ->get(route('admin.pengiriman.create'))
            ->assertForbidden();
    }

    public function test_form_web_menolak_jumlah_melebihi_stok_tersedia_setelah_cadangan_aktif(): void
    {
        $stokBeras = Stok::where('gudang_id', $this->gudang->id)
            ->where('komoditas_id', $this->beras->id)
            ->firstOrFail();

        $pengirimanTercadang = Pengiriman::create([
            'no_resi' => 'KP-20261224-WEB001',
            'gudang_asal_id' => $this->gudang->id,
            'kode_wilayah_tujuan' => $this->desa->kode,
            'pembuat_id' => $this->pengelola->id,
            'petugas_id' => $this->petugas->id,
            'status' => Pengiriman::STATUS_DISETUJUI,
            'is_contoh' => false,
        ]);

        Cadangan::create([
            'stok_id' => $stokBeras->id,
            'pengiriman_id' => $pengirimanTercadang->id,
            'jumlah' => '100.000',
            'status' => Cadangan::STATUS_AKTIF,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        $responsDitolak = $this->actingAs($this->pengelola)->post(route('panel.instansi.pengiriman.store'), [
            'laporan_id' => $this->laporanTerverifikasi->id,
            'gudang_asal_id' => $this->gudang->id,
            'petugas_id' => $this->petugas->id,
            'jadwal_berangkat' => '2026-12-25T08:00',
            'detail' => [
                ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '200,001'],
            ],
        ]);

        $responsDitolak->assertSessionHasErrors('detail.0.jumlah_dikirim');
        $this->assertDatabaseCount('pengiriman', 1);

        $responsBerhasil = $this->actingAs($this->pengelola)->post(route('panel.instansi.pengiriman.store'), [
            'laporan_id' => $this->laporanTerverifikasi->id,
            'gudang_asal_id' => $this->gudang->id,
            'petugas_id' => $this->petugas->id,
            'jadwal_berangkat' => '2026-12-25T08:00',
            'detail' => [
                ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '200'],
            ],
        ]);

        $responsBerhasil->assertRedirect(route('panel.instansi.pengiriman.index'));
        $responsBerhasil->assertSessionHas('sukses');
        $this->assertDatabaseCount('pengiriman', 2);
    }

    public function test_pengiriman_bertahap_menghasilkan_resi_unik_dan_menolak_melebihi_sisa_kebutuhan(): void
    {
        DB::table('detail_laporan')->insert([
            'laporan_id' => $this->laporanTerverifikasi->id,
            'komoditas_id' => $this->beras->id,
            'jumlah_dibutuhkan' => '250.000',
            'stok_dilaporkan' => '0.000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->pengelola)->post(route('panel.instansi.pengiriman.store'), [
            'laporan_id' => $this->laporanTerverifikasi->id,
            'gudang_asal_id' => $this->gudang->id,
            'petugas_id' => $this->petugas->id,
            'jadwal_berangkat' => '2026-12-25T08:00',
            'detail' => [
                ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '150'],
            ],
        ])->assertRedirect(route('panel.instansi.pengiriman.index'));

        $this->actingAs($this->pengelola)->post(route('panel.instansi.pengiriman.store'), [
            'laporan_id' => $this->laporanTerverifikasi->id,
            'gudang_asal_id' => $this->gudang->id,
            'petugas_id' => $this->petugas->id,
            'jadwal_berangkat' => '2026-12-26T08:00',
            'detail' => [
                ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '100,001'],
            ],
        ])->assertSessionHasErrors('detail');

        $this->actingAs($this->pengelola)->post(route('panel.instansi.pengiriman.store'), [
            'laporan_id' => $this->laporanTerverifikasi->id,
            'gudang_asal_id' => $this->gudang->id,
            'petugas_id' => $this->petugas->id,
            'jadwal_berangkat' => '2026-12-26T08:00',
            'detail' => [
                ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '100'],
            ],
        ])->assertRedirect(route('panel.instansi.pengiriman.index'));

        $daftarResi = Pengiriman::orderBy('id')->pluck('no_resi')->all();
        $this->assertCount(2, $daftarResi);
        $this->assertNotSame($daftarResi[0], $daftarResi[1]);

        $this->actingAs($this->pengelola)
            ->get(route('panel.instansi.pengiriman.create'))
            ->assertOk()
            ->assertDontSee('LAP-WEB-001');
    }

    public function test_endpoint_rekomendasi_json_mengalihkan_ke_gudang_pendukung_dan_menolak_laporan_belum_verifikasi(): void
    {
        $gudangPendukung = Gudang::create([
            'nama' => 'Gudang Pendukung Stok Besar',
            'instansi_id' => $this->instansi->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Pendukung No. 12',
            'latitude' => -6.9890,
            'longitude' => 107.6280,
            'aktif' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $this->gudang->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangPendukung->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => false,
        ]);

        Stok::create([
            'gudang_id' => $gudangPendukung->id,
            'komoditas_id' => $this->beras->id,
            'jumlah_fisik_layak' => '500.000',
            'is_contoh' => false,
        ]);

        DB::table('detail_laporan')->insert([
            'laporan_id' => $this->laporanTerverifikasi->id,
            'komoditas_id' => $this->beras->id,
            'jumlah_dibutuhkan' => '400.000',
            'stok_dilaporkan' => '0.000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->pengelola)
            ->getJson(route('panel.instansi.pengiriman.rekomendasi', $this->laporanTerverifikasi))
            ->assertOk()
            ->assertJsonPath('status_rekomendasi', LayananRekomendasiGudang::STATUS_REKOMENDASI_CAKUPAN_PENDUKUNG)
            ->assertJsonPath('menggunakan_fallback', false)
            ->assertJsonPath('gudang_rekomendasi.gudang_id', $gudangPendukung->id)
            ->assertJsonPath('gudang_rekomendasi.label_cakupan', 'Gudang pendukung kecamatan')
            ->assertJsonCount(2, 'daftar_kandidat');

        $laporanDiajukan = Laporan::create([
            'kode_laporan' => 'LAP-WEB-BELUM-VERIF',
            'pelapor_id' => $this->pelapor->id,
            'kode_wilayah' => $this->desa->kode,
            'jenis' => 'KEBUTUHAN_PANGAN',
            'deskripsi' => 'Belum diverifikasi.',
            'urgensi' => 'SEDANG',
            'status' => Laporan::STATUS_DIAJUKAN,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        $this->actingAs($this->pengelola)
            ->getJson(route('panel.instansi.pengiriman.rekomendasi', $laporanDiajukan))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('laporan_id');
    }

    public function test_daftar_dan_detail_pengiriman_terisolasi_antar_instansi(): void
    {
        $instansiLain = Instansi::create([
            'nama' => 'Bulog Cabang Bandung',
            'alamat' => 'Jl. Soekarno Hatta No. 10',
            'latitude' => -6.9450,
            'longitude' => 107.6100,
        ]);

        $gudangLain = Gudang::create([
            'nama' => 'Gudang Instansi Lain',
            'instansi_id' => $instansiLain->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Instansi Lain No. 2',
            'latitude' => -6.9850,
            'longitude' => 107.6250,
            'aktif' => true,
        ]);

        $petugasLain = User::factory()->create([
            'role' => Role::BadanResmi->value,
            'status' => StatusAkun::Aktif->value,
            'instansi_id' => $instansiLain->id,
        ]);
        $petugasLain->forceFill(['jabatan' => User::JABATAN_PETUGAS])->save();

        $pengirimanSendiri = Pengiriman::create([
            'no_resi' => 'KP-20261224-INS001',
            'laporan_id' => $this->laporanTerverifikasi->id,
            'gudang_asal_id' => $this->gudang->id,
            'kode_wilayah_tujuan' => $this->desa->kode,
            'pembuat_id' => $this->pengelola->id,
            'petugas_id' => $this->petugas->id,
            'jadwal_berangkat' => '2026-12-25 08:00:00',
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'is_contoh' => false,
        ]);

        $pengirimanInstansiLain = Pengiriman::create([
            'no_resi' => 'KP-20261224-INS002',
            'laporan_id' => $this->laporanTerverifikasi->id,
            'gudang_asal_id' => $gudangLain->id,
            'kode_wilayah_tujuan' => $this->desa->kode,
            'pembuat_id' => $petugasLain->id,
            'petugas_id' => $petugasLain->id,
            'jadwal_berangkat' => '2026-12-25 09:00:00',
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'is_contoh' => false,
        ]);

        $this->actingAs($this->pengelola)
            ->get(route('panel.instansi.pengiriman.index'))
            ->assertOk()
            ->assertSee($pengirimanSendiri->no_resi)
            ->assertDontSee($pengirimanInstansiLain->no_resi);

        $this->actingAs($this->pengelola)
            ->get(route('panel.instansi.pengiriman.show', $pengirimanSendiri))
            ->assertOk()
            ->assertSee($pengirimanSendiri->no_resi);

        $this->actingAs($this->pengelola)
            ->get(route('panel.instansi.pengiriman.show', $pengirimanInstansiLain))
            ->assertForbidden();
    }

    public function test_endpoint_rekomendasi_json_mengembalikan_fallback_luar_cakupan_saat_tanpa_cakupan(): void
    {
        DB::table('detail_laporan')->insert([
            'laporan_id' => $this->laporanTerverifikasi->id,
            'komoditas_id' => $this->beras->id,
            'jumlah_dibutuhkan' => '100.000',
            'stok_dilaporkan' => '0.000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->pengelola)
            ->getJson(route('panel.instansi.pengiriman.rekomendasi', $this->laporanTerverifikasi))
            ->assertOk()
            ->assertJsonPath('status_rekomendasi', LayananRekomendasiGudang::STATUS_REKOMENDASI_FALLBACK_INSTANSI)
            ->assertJsonPath('menggunakan_fallback', true)
            ->assertJsonPath('gudang_rekomendasi.gudang_id', $this->gudang->id)
            ->assertJsonPath('gudang_rekomendasi.label_cakupan', 'Di luar cakupan kecamatan');
    }

    public function test_halaman_verifikasi_laporan_menampilkan_tombol_buat_rencana_hanya_untuk_pengelola(): void
    {
        $urlBuatRencana = route('panel.instansi.pengiriman.create', ['laporan' => $this->laporanTerverifikasi->id]);

        $this->actingAs($this->pengelola)
            ->get(route('panel.instansi.laporan.show', $this->laporanTerverifikasi))
            ->assertOk()
            ->assertSee('Buat rencana pengiriman')
            ->assertSee($urlBuatRencana, false);

        $this->actingAs($this->petugas)
            ->get(route('panel.instansi.laporan.show', $this->laporanTerverifikasi))
            ->assertOk()
            ->assertDontSee('Buat rencana pengiriman');
    }

    public function test_halaman_layar_m14_mengirim_peta_stok_tersedia_setelah_dikurangi_cadangan_aktif(): void
    {
        $stokBeras = Stok::where('gudang_id', $this->gudang->id)
            ->where('komoditas_id', $this->beras->id)
            ->firstOrFail();

        $pengirimanTercadang = Pengiriman::create([
            'no_resi' => 'KP-20261224-M14001',
            'gudang_asal_id' => $this->gudang->id,
            'kode_wilayah_tujuan' => $this->desa->kode,
            'pembuat_id' => $this->pengelola->id,
            'petugas_id' => $this->petugas->id,
            'status' => Pengiriman::STATUS_DISETUJUI,
            'is_contoh' => false,
        ]);

        Cadangan::create([
            'stok_id' => $stokBeras->id,
            'pengiriman_id' => $pengirimanTercadang->id,
            'jumlah' => '75.500',
            'status' => Cadangan::STATUS_AKTIF,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        $this->actingAs($this->pengelola)
            ->get(route('panel.instansi.pengiriman.create'))
            ->assertOk()
            ->assertViewHas('stokTersediaPerGudang', function (array $peta): bool {
                return ($peta[$this->gudang->id][$this->beras->id] ?? null) === '224.500';
            });
    }

    public function test_jumlah_tampil_tanpa_titik_dan_titik_ribuan_dibaca_seribu(): void
    {
        $this->laporanTerverifikasi->detail()->create(['komoditas_id' => $this->beras->id, 'jumlah_dibutuhkan' => '1432.000']);
        Stok::where('gudang_id', $this->gudang->id)->update(['jumlah_fisik_layak' => '2000.000']);

        $this->actingAs($this->pengelola)
            ->get(route('panel.instansi.pengiriman.create', ['laporan' => $this->laporanTerverifikasi->id]))
            ->assertOk()
            ->assertSee('value="1432"', false)
            ->assertDontSee('1432.000')
            ->assertSee('id="tabel-stok-gudang"', false);

        $this->post(route('panel.instansi.pengiriman.store'), [
            'laporan_id' => $this->laporanTerverifikasi->id,
            'gudang_asal_id' => $this->gudang->id,
            'petugas_id' => $this->petugas->id,
            'jadwal_berangkat' => '2026-12-25T08:00',
            'detail' => [['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '1.000']],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('detail_pengiriman', ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => 1000]);
    }

    public function test_daftar_pengiriman_terbaru_di_atas_dan_urutannya_bisa_dibalik(): void
    {
        foreach (['KP-URUT-LAMA' => [3, Pengiriman::STATUS_DISETUJUI], 'KP-URUT-BARU' => [0, Pengiriman::STATUS_DIRENCANAKAN]] as $resi => [$hari, $status]) {
            $kiriman = Pengiriman::create([
                'no_resi' => $resi,
                'gudang_asal_id' => $this->gudang->id,
                'kode_wilayah_tujuan' => $this->desa->kode,
                'pembuat_id' => $this->pengelola->id,
                'petugas_id' => $this->petugas->id,
                'status' => $status,
                'is_contoh' => false,
            ]);
            Pengiriman::whereKey($kiriman->id)->toBase()->update(['updated_at' => now()->subDays($hari)]);
        }

        $url = fn (array $q = []) => route('panel.instansi.pengiriman.index', $q);
        $this->actingAs($this->pengelola);
        $this->get($url())->assertOk()->assertSee('Terakhir diubah')->assertSeeInOrder(['KP-URUT-BARU', 'KP-URUT-LAMA']);
        $this->get($url(['urut' => 'terlama']))->assertSeeInOrder(['KP-URUT-LAMA', 'KP-URUT-BARU'])->assertSee('urut=terlama', false);
        $this->get($url(['urut' => 'status']))->assertSeeInOrder(['KP-URUT-LAMA', 'KP-URUT-BARU']);
        $this->get($url(['urut' => 'ngawur']))->assertSeeInOrder(['KP-URUT-BARU', 'KP-URUT-LAMA']);
    }

    public function test_endpoint_rekomendasi_superadmin_melihat_lintas_instansi_dan_menolak_pengelola(): void
    {
        $instansiLain = Instansi::create([
            'nama' => 'Bulog Kanwil Jawa Barat',
            'alamat' => 'Jl. Soekarno Hatta No. 711',
            'latitude' => -6.9389,
            'longitude' => 107.6684,
        ]);

        $gudangUtamaInstansiLain = Gudang::create([
            'nama' => 'Gudang Utama Bulog Dayeuhkolot',
            'instansi_id' => $instansiLain->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Bulog Dayeuhkolot No. 1',
            'latitude' => -6.9870,
            'longitude' => 107.6250,
            'aktif' => true,
        ]);

        CakupanGudang::create([
            'gudang_id' => $gudangUtamaInstansiLain->id,
            'kode_kecamatan' => $this->kecamatan->kode,
            'is_utama' => true,
        ]);

        Stok::create([
            'gudang_id' => $gudangUtamaInstansiLain->id,
            'komoditas_id' => $this->beras->id,
            'jumlah_fisik_layak' => '600.000',
            'is_contoh' => false,
        ]);

        DB::table('detail_laporan')->insert([
            'laporan_id' => $this->laporanTerverifikasi->id,
            'komoditas_id' => $this->beras->id,
            'jumlah_dibutuhkan' => '100.000',
            'stok_dilaporkan' => '0.000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $superadmin = User::factory()->create([
            'role' => Role::Superadmin->value,
            'status' => StatusAkun::Aktif->value,
        ]);

        $this->actingAs($superadmin)
            ->getJson(route('admin.pengiriman.rekomendasi', $this->laporanTerverifikasi))
            ->assertOk()
            ->assertJsonPath('status_rekomendasi', LayananRekomendasiGudang::STATUS_REKOMENDASI_CAKUPAN_UTAMA)
            ->assertJsonPath('gudang_rekomendasi.gudang_id', $gudangUtamaInstansiLain->id)
            ->assertJsonCount(2, 'daftar_kandidat');

        $this->actingAs($this->pengelola)
            ->getJson(route('admin.pengiriman.rekomendasi', $this->laporanTerverifikasi))
            ->assertForbidden();
    }
}
