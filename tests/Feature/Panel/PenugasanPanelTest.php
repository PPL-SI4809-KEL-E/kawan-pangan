<?php

namespace Tests\Feature\Panel;

use App\Models\Instansi;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PSKE-149 · Panel menampilkan nama wilayah/instansi dan tidak menampilkan label sprint.
 */
class PenugasanPanelTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function panel_kepala_wilayah_menampilkan_nama_wilayah_dan_tanpa_label_sprint(): void
    {
        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat']);
        Wilayah::create(['kode' => '32.04', 'nama' => 'Kab. Bandung', 'kode_induk' => '32']);
        Wilayah::create(['kode' => '32.04.12', 'nama' => 'Dayeuhkolot', 'kode_induk' => '32.04']);
        $kepalaWilayah = User::factory()->kepalaWilayah('32.04.12')->create();

        $this->actingAs($kepalaWilayah)
            ->get(route('panel.wilayah'))
            ->assertOk()
            ->assertSee('Dayeuhkolot')
            ->assertSee('32.04.12')
            ->assertSee(route('panel.wilayah.penerimaan.index'))
            ->assertDontSee('Sprint 3');
    }

    #[Test]
    public function panel_kepala_wilayah_tetap_aman_bila_kode_wilayah_tidak_terdaftar(): void
    {
        $kepalaWilayah = User::factory()->kepalaWilayah('99.99.99')->create();

        $this->actingAs($kepalaWilayah)
            ->get(route('panel.wilayah'))
            ->assertOk()
            ->assertSee('99.99.99');
    }

    #[Test]
    public function panel_badan_resmi_menampilkan_nama_instansi_bukan_id(): void
    {
        $instansi = Instansi::create([
            'nama' => 'Perum Bulog Kanwil Jawa Barat',
            'alamat' => 'Jl. Soekarno Hatta, Kota Bandung',
            'latitude' => -6.9389,
            'longitude' => 107.6684,
        ]);
        $petugas = User::factory()->badanResmi($instansi->id)->create();

        $this->actingAs($petugas)
            ->get(route('panel.instansi'))
            ->assertOk()
            ->assertSee('Perum Bulog Kanwil Jawa Barat')
            ->assertDontSee('ID #'.$instansi->id);
    }
}
