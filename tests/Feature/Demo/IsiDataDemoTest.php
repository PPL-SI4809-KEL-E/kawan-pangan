<?php

namespace Tests\Feature\Demo;

use App\Console\Commands\IsiDataDemo;
use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Gudang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
