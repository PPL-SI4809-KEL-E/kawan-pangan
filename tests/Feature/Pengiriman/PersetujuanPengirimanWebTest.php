<?php

namespace Tests\Feature\Pengiriman;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Cadangan;
use App\Models\DetailPengiriman;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PersetujuanPengirimanWebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * @return array{
     *     instansi: Instansi,
     *     gudang: Gudang,
     *     beras: Komoditas,
     *     minyak: Komoditas,
     *     stokBeras: Stok,
     *     stokMinyak: Stok,
     *     pengelola: User,
     *     petugas: User,
     *     pengiriman: Pengiriman
     * }
     */
    private function siapkanSkenario(
        string $fisikBeras = '1000.000',
        string $fisikMinyak = '500.000',
        string $kirimBeras = '200.000',
        string $kirimMinyak = '50.000',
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
            'kode_gudang' => 'GDG-WEB-01',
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

        $pengelola = User::factory()->create([
            'name' => 'Pengelola Bulog',
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PENGELOLA,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansi->id,
        ]);

        $petugas = User::factory()->create([
            'name' => 'Petugas Lapangan',
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PETUGAS,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansi->id,
        ]);

        $pengiriman = Pengiriman::create([
            'no_resi' => 'KRM-2026-0201',
            'gudang_asal_id' => $gudang->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $pengelola->id,
            'penyetuju_id' => null,
            'petugas_id' => $petugas->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'disetujui_pada' => null,
            'jadwal_berangkat' => now()->addDay(),
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $beras->id,
            'jumlah_dikirim' => $kirimBeras,
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $minyak->id,
            'jumlah_dikirim' => $kirimMinyak,
        ]);

        return compact(
            'instansi',
            'gudang',
            'beras',
            'minyak',
            'stokBeras',
            'stokMinyak',
            'pengelola',
            'petugas',
            'pengiriman',
        );
    }

    public function test_pengelola_instansi_dapat_melihat_tombol_dan_menyetujui_pengiriman_lewat_web(): void
    {
        $data = $this->siapkanSkenario();

        $this->actingAs($data['pengelola'])
            ->get(route('panel.instansi.pengiriman.show', $data['pengiriman']))
            ->assertOk()
            ->assertSee('Setujui pengiriman')
            ->assertSee(route('panel.instansi.pengiriman.setujui', $data['pengiriman']));

        $this->actingAs($data['pengelola'])
            ->post(route('panel.instansi.pengiriman.setujui', $data['pengiriman']))
            ->assertRedirect(route('panel.instansi.pengiriman.show', $data['pengiriman']))
            ->assertSessionHas('sukses');

        $segar = $data['pengiriman']->fresh();
        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $segar->status);
        $this->assertSame($data['pengelola']->id, (int) $segar->penyetuju_id);
        $this->assertNotNull($segar->disetujui_pada);
        $this->assertSame(2, Cadangan::where('pengiriman_id', $segar->id)->aktif()->count());

        $this->actingAs($data['pengelola'])
            ->get(route('panel.instansi.pengiriman.show', $segar))
            ->assertOk()
            ->assertSee('Cadangan stok')
            ->assertSee('Aktif')
            ->assertSee('Pengelola Bulog')
            ->assertDontSee('Setujui pengiriman');
    }

    public function test_superadmin_dapat_membuka_detail_dan_menyetujui_pengiriman_lewat_rute_admin(): void
    {
        $data = $this->siapkanSkenario();
        $superadmin = User::factory()->create([
            'name' => 'Superadmin Pusat',
            'role' => Role::Superadmin,
            'status' => StatusAkun::Aktif,
            'instansi_id' => null,
        ]);

        $this->actingAs($superadmin)
            ->get(route('admin.pengiriman.show', $data['pengiriman']))
            ->assertOk()
            ->assertSee('Setujui pengiriman')
            ->assertSee(route('admin.pengiriman.setujui', $data['pengiriman']));

        $this->actingAs($superadmin)
            ->post(route('admin.pengiriman.setujui', $data['pengiriman']))
            ->assertRedirect(route('admin.pengiriman.show', $data['pengiriman']))
            ->assertSessionHas('sukses');

        $segar = $data['pengiriman']->fresh();
        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $segar->status);
        $this->assertSame($superadmin->id, (int) $segar->penyetuju_id);
        $this->assertSame(2, Cadangan::where('pengiriman_id', $segar->id)->aktif()->count());
    }

    public function test_petugas_tidak_melihat_tombol_dan_ditolak_saat_menyetujui_pengiriman(): void
    {
        $data = $this->siapkanSkenario();

        $this->actingAs($data['petugas'])
            ->get(route('panel.instansi.pengiriman.show', $data['pengiriman']))
            ->assertOk()
            ->assertDontSee('Setujui pengiriman');

        $this->actingAs($data['petugas'])
            ->post(route('panel.instansi.pengiriman.setujui', $data['pengiriman']))
            ->assertForbidden();

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $data['pengiriman']->fresh()->status);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $data['pengiriman']->id)->count());
    }

    public function test_pengelola_instansi_lain_dan_kepala_wilayah_ditolak_menyetujui_pengiriman(): void
    {
        $data = $this->siapkanSkenario();

        $instansiLain = Instansi::create([
            'nama' => 'Dinas Pangan Kota',
            'alamat' => 'Jl. Asia Afrika',
            'latitude' => -6.92,
            'longitude' => 107.61,
            'aktif' => true,
        ]);

        $pengelolaLain = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PENGELOLA,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansiLain->id,
        ]);

        $kepalaWilayah = User::factory()->create([
            'role' => Role::KepalaWilayah,
            'status' => StatusAkun::Aktif,
            'kode_wilayah' => '32.04.12',
        ]);

        $this->actingAs($pengelolaLain)
            ->post(route('panel.instansi.pengiriman.setujui', $data['pengiriman']))
            ->assertForbidden();

        $this->actingAs($kepalaWilayah)
            ->post(route('panel.instansi.pengiriman.setujui', $data['pengiriman']))
            ->assertForbidden();

        $this->actingAs($data['pengelola'])
            ->post(route('admin.pengiriman.setujui', $data['pengiriman']))
            ->assertForbidden();

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $data['pengiriman']->fresh()->status);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $data['pengiriman']->id)->count());
    }

    public function test_persetujuan_web_menampilkan_error_dan_rollback_saat_stok_tersedia_tidak_cukup(): void
    {
        $data = $this->siapkanSkenario(
            fisikBeras: '1000.000',
            fisikMinyak: '20.000',
            kirimBeras: '200.000',
            kirimMinyak: '50.000',
        );

        $urlDetail = route('panel.instansi.pengiriman.show', $data['pengiriman']);

        $this->actingAs($data['pengelola'])
            ->from($urlDetail)
            ->post(route('panel.instansi.pengiriman.setujui', $data['pengiriman']))
            ->assertRedirect($urlDetail)
            ->assertSessionHasErrors('stok');

        $segar = $data['pengiriman']->fresh();
        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $segar->status);
        $this->assertNull($segar->penyetuju_id);
        $this->assertNull($segar->disetujui_pada);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $segar->id)->count());
    }
}
