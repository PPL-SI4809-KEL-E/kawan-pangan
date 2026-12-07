<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\AmbangStatus;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PSKE-142 · Ringkasan angka nyata di Panel Superadmin (/admin).
 */
class DashboardRingkasanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    #[Test]
    public function panel_superadmin_menampilkan_ringkasan_antrean_dan_data_master(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        User::factory()->count(2)->create([
            'role' => Role::KepalaWilayah,
            'status' => StatusAkun::Menunggu,
        ]);
        User::factory()->create([
            'role' => Role::BadanResmi,
            'status' => StatusAkun::Aktif,
        ]);

        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat', 'kode_induk' => null]);
        Wilayah::create(['kode' => '32.04', 'nama' => 'Kab. Bandung', 'kode_induk' => '32']);
        Wilayah::create(['kode' => '32.04.12', 'nama' => 'Dayeuhkolot', 'kode_induk' => '32.04']);

        $instansi = Instansi::create([
            'nama' => 'Bulog Jawa Barat',
            'alamat' => 'Jl. Soekarno Hatta',
            'latitude' => -6.95,
            'longitude' => 107.63,
        ]);

        Gudang::create([
            'nama' => 'Gudang Aktif',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Raya 1',
            'latitude' => -6.98,
            'longitude' => 107.62,
            'aktif' => true,
        ]);
        Gudang::create([
            'nama' => 'Gudang Nonaktif',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Raya 2',
            'latitude' => -6.98,
            'longitude' => 107.63,
            'aktif' => false,
        ]);

        Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);
        Komoditas::create(['nama' => 'Minyak Goreng', 'satuan' => 'liter']);

        AmbangStatus::updateOrCreate(['id' => 1], ['kritis_hari' => 10, 'aman_hari' => 25]);

        $this->actingAs($superadmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('2 menunggu')
            ->assertSee('3 wilayah')
            ->assertSee('1/2 aktif')
            ->assertSee('2 komoditas')
            ->assertSee('1 instansi')
            ->assertSee('<10 / >25 hari');
    }

    #[Test]
    public function badge_semua_diperiksa_tampil_saat_tidak_ada_antrean_akun(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Semua diperiksa')
            ->assertSee('0 wilayah');
    }
}
