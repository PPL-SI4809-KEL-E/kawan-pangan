<?php

namespace Tests\Feature\Demo;

use App\Console\Commands\IsiDataDemo;
use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Gudang;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PSKE-147 · Command `kawan:data-demo` untuk data simulasi dan akun demo per role.
 */
class IsiDataDemoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function mengisi_data_simulasi_dan_akun_demo_aktif_per_role(): void
    {
        $this->artisan('kawan:data-demo', ['--password' => 'DemoPangan2026'])
            ->assertSuccessful();

        $this->assertGreaterThan(0, Gudang::query()->count());

        $kepala = User::query()->where('email', IsiDataDemo::AKUN_DEMO['kepala']['email'])->firstOrFail();
        $this->assertSame(Role::KepalaWilayah, $kepala->role);
        $this->assertSame(StatusAkun::Aktif, $kepala->status);
        $this->assertSame('32.04.12', $kepala->kode_wilayah);
        $this->assertTrue(Hash::check('DemoPangan2026', $kepala->password));

        $pengelola = User::query()->where('email', IsiDataDemo::AKUN_DEMO['pengelola']['email'])->firstOrFail();
        $this->assertTrue($pengelola->isPengelolaInstansi());

        $petugas = User::query()->where('email', IsiDataDemo::AKUN_DEMO['petugas']['email'])->firstOrFail();
        $this->assertTrue($petugas->isPetugasInstansi());
        $this->assertSame($pengelola->instansi_id, $petugas->instansi_id);
    }

    #[Test]
    public function akun_demo_bisa_masuk_ke_panel_sesuai_role(): void
    {
        $this->artisan('kawan:data-demo', ['--password' => 'DemoPangan2026'])->assertSuccessful();

        $this->post('/login', ['email' => IsiDataDemo::AKUN_DEMO['kepala']['email'], 'password' => 'DemoPangan2026'])
            ->assertRedirect(url('/panel/wilayah'));
    }

    #[Test]
    public function admin_demo_bisa_masuk_ke_panel_superadmin_tanpa_menyentuh_superadmin_utama(): void
    {
        config(['kawan_pangan.superadmin_email' => 'superadmin@kawanpangan.test']);
        User::factory()->create([
            'email' => 'superadmin@kawanpangan.test',
            'role' => Role::Superadmin,
            'status' => StatusAkun::Aktif,
            'password' => Hash::make('SandiUtamaTetap1'),
        ]);

        $this->artisan('kawan:data-demo', ['--password' => 'DemoPangan2026'])->assertSuccessful();

        $admin = User::query()->where('email', IsiDataDemo::AKUN_DEMO['admin']['email'])->firstOrFail();
        $this->assertSame(Role::Superadmin, $admin->role);
        $this->assertSame(StatusAkun::Aktif, $admin->status);
        $this->assertTrue((bool) $admin->is_contoh);
        $this->assertNull($admin->kode_wilayah);
        $this->assertNull($admin->instansi_id);

        $utama = User::query()->where('email', 'superadmin@kawanpangan.test')->firstOrFail();
        $this->assertTrue(Hash::check('SandiUtamaTetap1', $utama->password));

        $this->post('/login', ['email' => $admin->email, 'password' => 'DemoPangan2026'])
            ->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.dashboard'))->assertOk();
    }

    #[Test]
    public function aman_dijalankan_berulang_tanpa_duplikasi(): void
    {
        $this->artisan('kawan:data-demo', ['--password' => 'DemoPangan2026'])->assertSuccessful();
        $jumlahUser = User::query()->count();
        $jumlahGudang = Gudang::query()->count();

        $this->artisan('kawan:data-demo', ['--password' => 'DemoPangan2026'])->assertSuccessful();

        $this->assertSame($jumlahUser, User::query()->count());
        $this->assertSame($jumlahGudang, Gudang::query()->count());
    }

    #[Test]
    public function menolak_tanpa_kata_sandi_akun_demo(): void
    {
        config(['kawan_pangan.demo_password' => null]);

        $this->artisan('kawan:data-demo')->assertFailed();

        $this->assertSame(0, User::query()->where('email', 'like', '%@demo.kawanpangan.test')->count());
    }

    #[Test]
    public function opsi_tanpa_akun_hanya_mengisi_data_simulasi(): void
    {
        config(['kawan_pangan.demo_password' => null]);

        $this->artisan('kawan:data-demo', ['--tanpa-akun' => true])->assertSuccessful();

        $this->assertGreaterThan(0, Gudang::query()->count());
        $this->assertSame(0, User::query()->where('email', 'like', '%@demo.kawanpangan.test')->count());
    }

    #[Test]
    public function production_wajib_memakai_force(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('kawan:data-demo', ['--password' => 'DemoPangan2026'])->assertFailed();
        $this->assertSame(0, Gudang::query()->count());
    }

    #[Test]
    public function kepala_wilayah_demo_punya_laporan_contoh_per_status(): void
    {
        $this->artisan('kawan:data-demo', ['--password' => 'DemoPangan2026'])->assertSuccessful();
        $this->artisan('kawan:data-demo', ['--password' => 'DemoPangan2026'])->assertSuccessful();

        $kepala = User::query()->where('email', IsiDataDemo::AKUN_DEMO['kepala']['email'])->firstOrFail();
        $laporan = Laporan::query()->where('pelapor_id', $kepala->id)->with('detail')->get()->keyBy('kode_laporan');

        $this->assertCount(3, $laporan, 'Dijalankan dua kali tetap tiga laporan, tidak dobel.');
        $this->assertSame(Laporan::STATUS_DRAF, $laporan['LPR-DEMO-001']->status);
        $this->assertSame(Laporan::STATUS_DIAJUKAN, $laporan['LPR-DEMO-002']->status);
        $this->assertSame(Laporan::STATUS_DITOLAK, $laporan['LPR-DEMO-003']->status);
        $this->assertNotNull($laporan['LPR-DEMO-003']->alasan_penolakan);
        $this->assertTrue($laporan->every(fn (Laporan $l) => $l->is_contoh && $l->detail->count() === 1));

        $this->actingAs($kepala)->get(route('panel.wilayah.laporan.index'))
            ->assertOk()
            ->assertSee('LPR-DEMO-001')
            ->assertSee('LPR-DEMO-003');
    }

    #[Test]
    public function petugas_demo_ditugaskan_ke_satu_pengiriman_dan_bisa_berangkatkan(): void
    {
        $this->artisan('kawan:data-demo', ['--password' => 'DemoPangan2026'])->assertSuccessful();

        $petugas = User::query()->where('email', IsiDataDemo::AKUN_DEMO['petugas']['email'])->firstOrFail();
        $pengiriman = Pengiriman::query()->where('no_resi', IsiDataDemo::RESI_PETUGAS_DEMO)->firstOrFail();

        $this->assertSame($petugas->id, $pengiriman->petugas_id);
        $this->assertTrue($petugas->can('update', $pengiriman));
        $this->assertTrue($petugas->can('updateCheckpoint', $pengiriman));
    }

    #[Test]
    public function tanggal_pengiriman_memakai_nama_bulan_indonesia(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 10:00', config('app.timezone')));

        try {
            $this->artisan('kawan:data-demo', ['--password' => 'DemoPangan2026'])->assertSuccessful();
            $petugas = User::query()->where('email', IsiDataDemo::AKUN_DEMO['petugas']['email'])->firstOrFail();
            $pengiriman = Pengiriman::query()->where('no_resi', IsiDataDemo::RESI_PETUGAS_DEMO)->firstOrFail();

            $this->actingAs($petugas)->get(route('panel.instansi.pengiriman.index'))
                ->assertOk()
                ->assertSee('09 Des 2026 08:00')
                ->assertDontSee('09 Dec 2026');

            $this->actingAs($petugas)->get(route('panel.instansi.pengiriman.show', $pengiriman))
                ->assertOk()
                ->assertSee('Des 2026')
                ->assertDontSee('Dec 2026');
        } finally {
            Carbon::setTestNow();
        }
    }
}
