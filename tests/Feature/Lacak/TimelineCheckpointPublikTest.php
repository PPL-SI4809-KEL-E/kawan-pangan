<?php

namespace Tests\Feature\Lacak;

use App\Models\Checkpoint;
use App\Models\Pengiriman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PSKE-143 · Timeline checkpoint di halaman lacak publik tanpa data pribadi petugas.
 */
class TimelineCheckpointPublikTest extends TestCase
{
    use DataLacak;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        RateLimiter::clear('lacak');
    }

    #[Test]
    public function timeline_checkpoint_tampil_terbaru_di_atas(): void
    {
        $pengiriman = $this->buatPengiriman(Pengiriman::STATUS_TIBA);
        $this->tambahCheckpoint($pengiriman, Checkpoint::JENIS_BERANGKAT, '2026-12-08 07:15:00', 'Gudang Bulog Gedebage');
        $this->tambahCheckpoint($pengiriman, Checkpoint::JENIS_PERJALANAN, '2026-12-08 09:40:00', 'Jl. Soekarno Hatta, Bandung');
        $this->tambahCheckpoint($pengiriman, Checkpoint::JENIS_TIBA, '2026-12-08 11:05:00', 'Kantor Kecamatan Dayeuhkolot');

        $this->get(route('lacak.index', ['resi' => 'KRM-2026-0001']))
            ->assertOk()
            ->assertSeeInOrder([
                'Tiba di tujuan · Kantor Kecamatan Dayeuhkolot', '08 Des 2026 11:05',
                'Checkpoint perjalanan · Jl. Soekarno Hatta, Bandung', '08 Des 2026 09:40',
                'Berangkat dari gudang · Gudang Bulog Gedebage', '08 Des 2026 07:15',
            ])
            ->assertSee('data-checkpoint="TIBA"', false);
    }

    #[Test]
    public function data_pribadi_petugas_tidak_pernah_tampil(): void
    {
        $pengiriman = $this->buatPengiriman();
        $this->tambahCheckpoint($pengiriman, Checkpoint::JENIS_BERANGKAT, '2026-12-08 07:15:00', 'Gudang Bulog Gedebage');
        $this->tambahCheckpoint($pengiriman, Checkpoint::JENIS_PERJALANAN, '2026-12-08 09:40:00', 'Tol Cileunyi');

        $this->get(route('lacak.index', ['resi' => 'KRM-2026-0001']))
            ->assertOk()
            ->assertDontSee('Budi Santoso Petugas')
            ->assertDontSee('budi.petugas@bulog.test')
            ->assertDontSee('Pak Asep')
            ->assertDontSee('0812-3456-7890')
            ->assertDontSee('rahasia-foto.jpg')
            ->assertDontSee('-6.9512345')
            ->assertDontSee('107.6987654')
            ->assertDontSee('/foto', false);
    }

    #[Test]
    public function pengiriman_belum_berangkat_diberi_keterangan(): void
    {
        $this->buatPengiriman(Pengiriman::STATUS_DISETUJUI);

        $this->get(route('lacak.index', ['resi' => 'KRM-2026-0001']))
            ->assertOk()
            ->assertSee('Siap berangkat')
            ->assertSee('data-lacak="belum-berangkat"', false)
            ->assertSee('Riwayat muncul setelah pengiriman diberangkatkan');
    }
}
