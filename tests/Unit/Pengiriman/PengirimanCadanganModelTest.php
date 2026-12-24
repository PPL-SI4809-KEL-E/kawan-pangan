<?php

namespace Tests\Unit\Pengiriman;

use App\Models\Cadangan;
use App\Models\Pengiriman;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PengirimanCadanganModelTest extends TestCase
{
    #[Test]
    public function status_bisa_dibatalkan_hanya_mencakup_direncanakan_dan_disetujui(): void
    {
        $this->assertSame(
            [Pengiriman::STATUS_DIRENCANAKAN, Pengiriman::STATUS_DISETUJUI],
            Pengiriman::STATUS_BISA_DIBATALKAN,
        );

        $direncanakan = new Pengiriman(['status' => Pengiriman::STATUS_DIRENCANAKAN]);
        $disetujui = new Pengiriman(['status' => Pengiriman::STATUS_DISETUJUI]);
        $dikirim = new Pengiriman(['status' => Pengiriman::STATUS_DIKIRIM]);
        $tiba = new Pengiriman(['status' => Pengiriman::STATUS_TIBA]);
        $selesai = new Pengiriman(['status' => Pengiriman::STATUS_SELESAI]);
        $dibatalkan = new Pengiriman(['status' => Pengiriman::STATUS_DIBATALKAN]);

        $this->assertTrue($direncanakan->bisaDibatalkan());
        $this->assertTrue($disetujui->bisaDibatalkan());
        $this->assertFalse($dikirim->bisaDibatalkan());
        $this->assertFalse($tiba->bisaDibatalkan());
        $this->assertFalse($selesai->bisaDibatalkan());
        $this->assertFalse($dibatalkan->bisaDibatalkan());
    }

    #[Test]
    public function info_status_mengembalikan_label_dan_kelas_badge_yang_tepat(): void
    {
        $pemetaan = [
            Pengiriman::STATUS_DIRENCANAKAN => ['label' => 'Direncanakan', 'kelas' => 'badge-netral'],
            Pengiriman::STATUS_DISETUJUI => ['label' => 'Siap berangkat', 'kelas' => 'badge-info'],
            Pengiriman::STATUS_DIKIRIM => ['label' => 'Dalam perjalanan', 'kelas' => 'badge-waspada'],
            Pengiriman::STATUS_TIBA => ['label' => 'Tiba di tujuan', 'kelas' => 'badge-aman'],
            Pengiriman::STATUS_SELESAI => ['label' => 'Selesai diterima', 'kelas' => 'badge-aman'],
            Pengiriman::STATUS_DIBATALKAN => ['label' => 'Dibatalkan', 'kelas' => 'badge-kritis'],
        ];

        foreach ($pemetaan as $status => $ekspektasi) {
            $model = new Pengiriman(['status' => $status]);
            $this->assertSame($ekspektasi, $model->infoStatus());
        }
    }

    #[Test]
    public function helper_adalah_aktif_pada_cadangan_hanya_true_untuk_status_aktif(): void
    {
        $aktif = new Cadangan(['status' => Cadangan::STATUS_AKTIF]);
        $selesai = new Cadangan(['status' => Cadangan::STATUS_SELESAI]);
        $batal = new Cadangan(['status' => Cadangan::STATUS_BATAL]);

        $this->assertTrue($aktif->adalahAktif());
        $this->assertFalse($selesai->adalahAktif());
        $this->assertFalse($batal->adalahAktif());
    }
}
