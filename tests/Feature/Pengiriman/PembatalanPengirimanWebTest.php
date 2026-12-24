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

class PembatalanPengirimanWebTest extends TestCase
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
     *     stokBeras: Stok,
     *     pengelola: User,
     *     petugas: User,
     *     pengiriman: Pengiriman
     * }
     */
    private function siapkanSkenarioWeb(
        string $fisikBeras = '500.000',
        string $kirimBeras = '350.000',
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
            'kode_gudang' => 'GDG-WEB-BATAL-01',
            'nama' => 'Gudang Utama Dayeuhkolot',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Raya Dayeuhkolot',
            'latitude' => -6.98,
            'longitude' => 107.62,
            'aktif' => true,
        ]);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);

        $stokBeras = Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => $fisikBeras,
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
            'no_resi' => 'KRM-WEB-BATAL-001',
            'gudang_asal_id' => $gudang->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $pengelola->id,
            'petugas_id' => $petugas->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'jadwal_berangkat' => now()->addDay(),
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $beras->id,
            'jumlah_dikirim' => $kirimBeras,
        ]);

        return compact('instansi', 'gudang', 'beras', 'stokBeras', 'pengelola', 'petugas', 'pengiriman');
    }

    public function test_pengelola_dapat_membatalkan_pengiriman_disetujui_lewat_web_melepas_cadangan_dan_memulihkan_daftar_stok(): void
    {
        $env = $this->siapkanSkenarioWeb(fisikBeras: '500.000', kirimBeras: '350.000');

        // Setujui dulu agar terbentuk cadangan aktif 350 kg.
        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.setujui', $env['pengiriman']))
            ->assertSessionHas('sukses');

        $this->actingAs($env['pengelola'])
            ->get(route('panel.instansi.stok.index', ['gudang' => $env['gudang']->id]))
            ->assertOk()
            ->assertSeeInOrder(['Beras Medium', '500', '350', '150']);

        $this->actingAs($env['pengelola'])
            ->get(route('panel.instansi.pengiriman.show', $env['pengiriman']))
            ->assertOk()
            ->assertSee('Batalkan pengiriman')
            ->assertSee(route('panel.instansi.pengiriman.batalkan', $env['pengiriman']));

        // Batalkan pengiriman melalui web dengan alasan wajib.
        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.batalkan', $env['pengiriman']), [
                'alasan_batal' => 'Akses jalan tertutup longsor',
            ])
            ->assertRedirect(route('panel.instansi.pengiriman.show', $env['pengiriman']))
            ->assertSessionHas('sukses');

        $segar = $env['pengiriman']->fresh();
        $this->assertSame(Pengiriman::STATUS_DIBATALKAN, $segar->status);
        $this->assertSame('Akses jalan tertutup longsor', $segar->alasan_batal);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $segar->id)->aktif()->count());
        $this->assertSame(1, Cadangan::where('pengiriman_id', $segar->id)->batal()->count());

        // Halaman detail menampilkan alasan pembatalan dan menyembunyikan tombol aksi.
        $this->actingAs($env['pengelola'])
            ->get(route('panel.instansi.pengiriman.show', $segar))
            ->assertOk()
            ->assertSee('Pengiriman dibatalkan')
            ->assertSee('Akses jalan tertutup longsor')
            ->assertSee('Batal')
            ->assertDontSee('Batalkan pengiriman')
            ->assertDontSee('Berangkatkan pengiriman');

        // Daftar stok langsung menampilkan cadangan 0 dan tersedia kembali 500.
        $this->actingAs($env['pengelola'])
            ->get(route('panel.instansi.stok.index', ['gudang' => $env['gudang']->id]))
            ->assertOk()
            ->assertSeeInOrder(['Beras Medium', '500', '0', '500']);

        // Filter status DIBATALKAN menampilkan pengiriman yang dibatalkan.
        $this->actingAs($env['pengelola'])
            ->get(route('panel.instansi.pengiriman.index', ['status' => Pengiriman::STATUS_DIBATALKAN]))
            ->assertOk()
            ->assertSee($segar->no_resi)
            ->assertSee('Dibatalkan');
    }

    public function test_pengelola_dapat_membatalkan_pengiriman_direncanakan_lewat_web(): void
    {
        $env = $this->siapkanSkenarioWeb();

        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.batalkan', $env['pengiriman']), [
                'alasan_batal' => 'Rencana digabung ke jadwal berikutnya',
            ])
            ->assertRedirect(route('panel.instansi.pengiriman.show', $env['pengiriman']))
            ->assertSessionHas('sukses');

        $segar = $env['pengiriman']->fresh();
        $this->assertSame(Pengiriman::STATUS_DIBATALKAN, $segar->status);
        $this->assertSame('Rencana digabung ke jadwal berikutnya', $segar->alasan_batal);

        $this->actingAs($env['pengelola'])
            ->get(route('panel.instansi.pengiriman.show', $segar))
            ->assertOk()
            ->assertSee('Rencana digabung ke jadwal berikutnya')
            ->assertDontSee('Setujui pengiriman')
            ->assertDontSee('Batalkan pengiriman');
    }

    public function test_superadmin_dapat_membatalkan_pengiriman_lewat_rute_admin(): void
    {
        $env = $this->siapkanSkenarioWeb();
        $superadmin = User::factory()->create([
            'name' => 'Superadmin Pusat',
            'role' => Role::Superadmin,
            'status' => StatusAkun::Aktif,
            'instansi_id' => null,
        ]);

        $this->actingAs($superadmin)
            ->post(route('admin.pengiriman.setujui', $env['pengiriman']))
            ->assertSessionHas('sukses');

        $this->actingAs($superadmin)
            ->get(route('admin.pengiriman.show', $env['pengiriman']))
            ->assertOk()
            ->assertSee('Batalkan pengiriman')
            ->assertSee(route('admin.pengiriman.batalkan', $env['pengiriman']));

        $this->actingAs($superadmin)
            ->post(route('admin.pengiriman.batalkan', $env['pengiriman']), [
                'alasan_batal' => 'Pengalihan distribusi tingkat provinsi',
            ])
            ->assertRedirect(route('admin.pengiriman.show', $env['pengiriman']))
            ->assertSessionHas('sukses');

        $segar = $env['pengiriman']->fresh();
        $this->assertSame(Pengiriman::STATUS_DIBATALKAN, $segar->status);
        $this->assertSame('Pengalihan distribusi tingkat provinsi', $segar->alasan_batal);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $segar->id)->aktif()->count());
        $this->assertSame(1, Cadangan::where('pengiriman_id', $segar->id)->batal()->count());
    }

    public function test_pembatalan_web_menolak_alasan_batal_kosong_dan_terlalu_panjang(): void
    {
        $env = $this->siapkanSkenarioWeb();

        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.setujui', $env['pengiriman']))
            ->assertSessionHas('sukses');

        $urlDetail = route('panel.instansi.pengiriman.show', $env['pengiriman']);

        foreach (['', '   ', str_repeat('x', 256)] as $alasanInvalid) {
            $this->actingAs($env['pengelola'])
                ->from($urlDetail)
                ->post(route('panel.instansi.pengiriman.batalkan', $env['pengiriman']), [
                    'alasan_batal' => $alasanInvalid,
                ])
                ->assertRedirect($urlDetail)
                ->assertSessionHasErrors('alasan_batal');
        }

        $segar = $env['pengiriman']->fresh();
        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $segar->status);
        $this->assertNull($segar->alasan_batal);
        $this->assertSame(1, Cadangan::where('pengiriman_id', $segar->id)->aktif()->count());
    }

    public function test_petugas_tidak_melihat_form_dan_ditolak_403_saat_membatalkan_pengiriman(): void
    {
        $env = $this->siapkanSkenarioWeb();

        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.setujui', $env['pengiriman']))
            ->assertSessionHas('sukses');

        $this->actingAs($env['petugas'])
            ->get(route('panel.instansi.pengiriman.show', $env['pengiriman']))
            ->assertOk()
            ->assertDontSee('Batalkan pengiriman');

        $this->actingAs($env['petugas'])
            ->post(route('panel.instansi.pengiriman.batalkan', $env['pengiriman']), [
                'alasan_batal' => 'Petugas mencoba membatalkan',
            ])
            ->assertForbidden();

        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $env['pengiriman']->fresh()->status);
        $this->assertSame(1, Cadangan::where('pengiriman_id', $env['pengiriman']->id)->aktif()->count());
    }

    public function test_pengelola_instansi_lain_kepala_wilayah_dan_non_superadmin_ke_rute_admin_ditolak_403(): void
    {
        $env = $this->siapkanSkenarioWeb();

        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.setujui', $env['pengiriman']))
            ->assertSessionHas('sukses');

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
            ->post(route('panel.instansi.pengiriman.batalkan', $env['pengiriman']), [
                'alasan_batal' => 'Coba batalkan lintas instansi',
            ])
            ->assertForbidden();

        $this->actingAs($kepalaWilayah)
            ->post(route('panel.instansi.pengiriman.batalkan', $env['pengiriman']), [
                'alasan_batal' => 'Coba batalkan oleh kepala wilayah',
            ])
            ->assertForbidden();

        $this->actingAs($env['pengelola'])
            ->post(route('admin.pengiriman.batalkan', $env['pengiriman']), [
                'alasan_batal' => 'Coba akses rute admin',
            ])
            ->assertForbidden();

        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $env['pengiriman']->fresh()->status);
        $this->assertSame(1, Cadangan::where('pengiriman_id', $env['pengiriman']->id)->aktif()->count());
    }
}
