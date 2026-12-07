<?php

namespace Tests\Feature\Laporan;

use App\Models\Laporan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PSKE-119 · Layar M-08: daftar dan pantau status laporan milik wilayah.
 */
class DaftarLaporanSayaTest extends TestCase
{
    use DataLaporan;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    #[Test]
    public function tamu_diarahkan_ke_login(): void
    {
        $this->get(route('panel.wilayah.laporan.index'))->assertRedirect(route('login'));
    }

    #[Test]
    public function badan_resmi_dan_superadmin_tidak_boleh_membuka_daftar(): void
    {
        $this->actingAs(User::factory()->badanResmi()->create())
            ->get(route('panel.wilayah.laporan.index'))->assertForbidden();

        $this->actingAs(User::factory()->superadmin()->create())
            ->get(route('panel.wilayah.laporan.index'))->assertForbidden();
    }

    #[Test]
    public function hanya_laporan_dalam_wilayah_sendiri_yang_tampil(): void
    {
        $saya = $this->kepalaWilayah('32.04.12');
        $lain = $this->kepalaWilayah('32.73.01');
        $milikSaya = $this->buatLaporan($saya, ['kode_laporan' => 'LPR-MILIK-SAYA']);
        $this->buatLaporan($lain, ['kode_laporan' => 'LPR-WILAYAH-LAIN']);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.index'))
            ->assertOk()
            ->assertSee('LPR-MILIK-SAYA')
            ->assertDontSee('LPR-WILAYAH-LAIN')
            ->assertSee('data-laporan-id="'.$milikSaya->id.'"', false);
    }

    #[Test]
    public function kepala_wilayah_kabupaten_melihat_laporan_kecamatan_di_bawahnya(): void
    {
        $kecamatan = $this->kepalaWilayah('32.04.12');
        $kabupaten = $this->kepalaWilayah('32.04');
        $this->buatLaporan($kecamatan, ['kode_laporan' => 'LPR-KECAMATAN']);

        $this->actingAs($kabupaten)
            ->get(route('panel.wilayah.laporan.index'))
            ->assertOk()
            ->assertSee('LPR-KECAMATAN');
    }

    #[Test]
    public function badge_status_dan_jumlah_per_status_tampil(): void
    {
        $saya = $this->kepalaWilayah();
        $this->buatLaporan($saya, ['status' => Laporan::STATUS_DRAF]);
        $this->buatLaporan($saya, ['status' => Laporan::STATUS_DIAJUKAN]);
        $this->buatLaporan($saya, ['status' => Laporan::STATUS_DITOLAK]);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.index'))
            ->assertOk()
            ->assertSee('<span class="badge badge-netral">Draf</span>', false)
            ->assertSee('<span class="badge badge-info">Diajukan</span>', false)
            ->assertSee('<span class="badge badge-kritis">Ditolak</span>', false)
            ->assertSeeInOrder(['Semua', '(3)', 'Draf', '(1)', 'Diajukan', '(1)', 'Diverifikasi', '(0)']);
    }

    #[Test]
    public function filter_status_hanya_menampilkan_status_terpilih(): void
    {
        $saya = $this->kepalaWilayah();
        $this->buatLaporan($saya, ['kode_laporan' => 'LPR-DRAF', 'status' => Laporan::STATUS_DRAF]);
        $this->buatLaporan($saya, ['kode_laporan' => 'LPR-AJU', 'status' => Laporan::STATUS_DIAJUKAN]);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.index', ['status' => Laporan::STATUS_DIAJUKAN]))
            ->assertOk()
            ->assertSee('LPR-AJU')
            ->assertDontSee('LPR-DRAF');
    }

    #[Test]
    public function filter_status_tidak_dikenal_ditolak(): void
    {
        $saya = $this->kepalaWilayah();

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.index', ['status' => 'NGAWUR']))
            ->assertSessionHasErrors('status');
    }

    #[Test]
    public function pesan_kosong_sesuai_keadaan(): void
    {
        $saya = $this->kepalaWilayah();

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.index'))
            ->assertSee('Belum ada laporan kebutuhan di wilayah Anda.');

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.index', ['status' => Laporan::STATUS_SELESAI]))
            ->assertSee('Tidak ada laporan berstatus Selesai.');
    }

    #[Test]
    public function menu_sidebar_laporan_kebutuhan_aktif(): void
    {
        $this->actingAs($this->kepalaWilayah())
            ->get(route('panel.wilayah.laporan.index'))
            ->assertSee('href="'.route('panel.wilayah.laporan.index').'"', false)
            ->assertSee('aria-current="page"', false);
    }

    #[Test]
    public function tile_laporan_di_dashboard_kepala_wilayah_aktif_mengarah_ke_daftar(): void
    {
        $this->actingAs($this->kepalaWilayah())
            ->get(route('panel.wilayah'))
            ->assertOk()
            ->assertSee('href="'.route('panel.wilayah.laporan.index').'"', false)
            ->assertSee('Buka daftar laporan');
    }

    #[Test]
    public function jenis_dan_urgensi_tampil_dengan_label_ramah(): void
    {
        $saya = $this->kepalaWilayah();
        $this->buatLaporan($saya, [
            'kode_laporan' => 'LPR-LABEL',
            'jenis' => 'KEKURANGAN_STOK',
            'urgensi' => 'TINGGI',
        ]);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.index'))
            ->assertOk()
            ->assertSee('Kekurangan stok')
            ->assertSee('Tinggi')
            ->assertDontSee('KEKURANGAN_STOK')
            ->assertDontSee('>TINGGI<', false);
    }

    #[Test]
    public function keadaan_kosong_memakai_komponen_state_dan_tautan_reset_filter(): void
    {
        $saya = $this->kepalaWilayah();

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.index', ['status' => Laporan::STATUS_SELESAI]))
            ->assertOk()
            ->assertSee('class="state', false)
            ->assertSee('Lihat semua status');
    }
}
