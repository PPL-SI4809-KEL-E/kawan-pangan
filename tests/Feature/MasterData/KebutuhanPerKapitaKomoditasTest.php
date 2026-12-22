<?php

namespace Tests\Feature\MasterData;

use App\Models\Komoditas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Superadmin bisa mengatur kebutuhan per kapita harian komoditas lewat form,
 * supaya peta bisa menghitung kebutuhan teoretis wilayah (penduduk × per kapita).
 */
class KebutuhanPerKapitaKomoditasTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->superadmin()->create();
    }

    #[Test]
    public function tambah_komoditas_dengan_kebutuhan_per_kapita_koma_desimal(): void
    {
        $this->actingAs($this->admin)->post(route('admin.komoditas.store'), [
            'nama' => 'Beras', 'satuan' => 'kg', 'kebutuhan_per_kapita_harian' => '0,205',
        ])->assertRedirect(route('admin.komoditas.index'))->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(0.205, (float) Komoditas::where('nama', 'Beras')->value('kebutuhan_per_kapita_harian'), 0.0001);
    }

    #[Test]
    public function kebutuhan_per_kapita_boleh_kosong(): void
    {
        $this->actingAs($this->admin)->post(route('admin.komoditas.store'), [
            'nama' => 'Jagung', 'satuan' => 'kg', 'kebutuhan_per_kapita_harian' => '',
        ])->assertSessionHasNoErrors();

        $this->assertNull(Komoditas::where('nama', 'Jagung')->value('kebutuhan_per_kapita_harian'));
    }

    #[Test]
    public function ubah_komoditas_mengisi_kebutuhan_per_kapita(): void
    {
        $komoditas = Komoditas::create(['nama' => 'Gula Pasir', 'satuan' => 'kg']);

        $this->actingAs($this->admin)->patch(route('admin.komoditas.update', $komoditas), [
            'nama' => 'Gula Pasir', 'satuan' => 'kg', 'kebutuhan_per_kapita_harian' => '0.02',
        ])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(0.02, (float) $komoditas->fresh()->kebutuhan_per_kapita_harian, 0.0001);
    }

    #[Test]
    public function nilai_tidak_valid_ditolak(): void
    {
        foreach (['0', '-1', 'abc', '0,12345', '1001'] as $nilai) {
            $this->actingAs($this->admin)->post(route('admin.komoditas.store'), [
                'nama' => 'Uji '.$nilai, 'satuan' => 'kg', 'kebutuhan_per_kapita_harian' => $nilai,
            ])->assertSessionHasErrors('kebutuhan_per_kapita_harian');
        }

        $this->assertSame(0, Komoditas::count());
    }

    #[Test]
    public function form_dan_daftar_menampilkan_kebutuhan_per_kapita(): void
    {
        $komoditas = Komoditas::create(['nama' => 'Beras', 'satuan' => 'kg', 'kebutuhan_per_kapita_harian' => '0.205']);
        Komoditas::create(['nama' => 'Jagung', 'satuan' => 'kg']);

        $this->actingAs($this->admin)->get(route('admin.komoditas.edit', $komoditas))
            ->assertOk()->assertSee('value="0,205"', false);

        $this->actingAs($this->admin)->get(route('admin.komoditas.index'))
            ->assertOk()->assertSee('0,205 kg')->assertSee('Belum diatur');
    }
}
