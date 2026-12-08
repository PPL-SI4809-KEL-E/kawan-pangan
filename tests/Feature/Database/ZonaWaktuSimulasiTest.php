<?php

namespace Tests\Feature\Database;

use App\Models\Cadangan;
use App\Models\MutasiStok;
use App\Models\Stok;
use Database\Seeders\DataSimulasiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PSKE-148 · Zona waktu aplikasi WIB dan waktu data simulasi tidak di masa depan.
 */
class ZonaWaktuSimulasiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function zona_waktu_bawaan_aplikasi_adalah_wib(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', date_default_timezone_get());
        $this->assertSame('+07:00', now()->format('P'));
    }

    #[Test]
    public function seeder_yang_dijalankan_pagi_hari_tidak_membuat_waktu_di_masa_depan(): void
    {
        $sekarang = Carbon::today()->setTime(7, 30);
        Carbon::setTestNow($sekarang);

        $this->seed(DataSimulasiSeeder::class);

        $this->assertTrue(Stok::query()->max('diperbarui_pada') <= $sekarang->format('Y-m-d H:i:s'));
        $this->assertTrue(MutasiStok::query()->max('waktu') <= $sekarang->format('Y-m-d H:i:s.000'));
        $this->assertTrue(Cadangan::query()->max('dibuat_pada') <= $sekarang->format('Y-m-d H:i:s'));

        // Penyaluran hari ini tetap tercatat, hanya jamnya ditahan pada saat seeder dijalankan.
        $this->assertSame(
            $sekarang->format('Y-m-d H:i:s'),
            Carbon::parse(MutasiStok::query()->where('ref_operasi', 'SIM-GDG-BDG-01-BERAS-H00-SALUR')->value('waktu'))->format('Y-m-d H:i:s'),
        );
    }

    #[Test]
    public function seeder_yang_dijalankan_malam_hari_memakai_jam_simulasi_biasa(): void
    {
        Carbon::setTestNow(Carbon::today()->setTime(21, 0));

        $this->seed(DataSimulasiSeeder::class);

        $this->assertSame(
            Carbon::today()->setTime(10, 0)->format('Y-m-d H:i:s'),
            Carbon::parse(MutasiStok::query()->where('ref_operasi', 'SIM-GDG-BDG-01-BERAS-H00-SALUR')->value('waktu'))->format('Y-m-d H:i:s'),
        );
    }
}
