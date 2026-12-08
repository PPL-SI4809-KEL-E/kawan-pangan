<?php

namespace Tests\Feature\Database;

use App\Models\CakupanGudang;
use App\Models\Gudang;
use App\Models\Wilayah;
use Database\Seeders\DataSimulasiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PSKE-147 · Data simulasi memuat satu kecamatan tanpa gudang, supaya penanda
 * "Belum tercakup" di peta (PBI-28) bisa ditunjukkan saat demo dan UAT.
 */
class KecamatanTanpaGudangSimulasiTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_membuat_baleendah_tanpa_gudang_dan_cakupan(): void
    {
        $this->seed(DataSimulasiSeeder::class);

        $baleendah = Wilayah::find('32.04.14');
        $this->assertNotNull($baleendah);
        $this->assertSame('Baleendah', $baleendah->nama);
        $this->assertSame('32.04', $baleendah->kode_induk);

        $this->assertFalse(Gudang::where('kode_wilayah', 'like', '32.04.14%')->exists());
        $this->assertFalse(CakupanGudang::where('kode_kecamatan', '32.04.14')->exists());
    }

    public function test_peta_kecamatan_menampilkan_baleendah_tanpa_gudang(): void
    {
        $this->seed(DataSimulasiSeeder::class);

        $wilayah = collect($this->getJson('/api/peta?level=3&kode_induk=32.04')->assertOk()->json('wilayah'))
            ->keyBy('kode_wilayah');

        $this->assertSame(0, $wilayah['32.04.14']['jumlah_gudang']);
        $this->assertGreaterThan(0, $wilayah['32.04.12']['jumlah_gudang']);
    }
}
