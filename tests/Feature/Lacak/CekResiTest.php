<?php

namespace Tests\Feature\Lacak;

use App\Models\Pengiriman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PSKE-143 · Halaman cek resi publik dan pesan resi tidak ditemukan.
 */
class CekResiTest extends TestCase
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
    public function halaman_lacak_terbuka_tanpa_login(): void
    {
        $this->get(route('lacak.index'))
            ->assertOk()
            ->assertSee('Lacak pengiriman')
            ->assertSee('name="resi"', false)
            ->assertDontSee('data-lacak=', false);
    }

    #[Test]
    public function resi_ditemukan_menampilkan_status_asal_tujuan_dan_muatan(): void
    {
        $this->buatPengiriman(Pengiriman::STATUS_DIKIRIM);

        $this->get(route('lacak.index', ['resi' => 'KRM-2026-0001']))
            ->assertOk()
            ->assertSee('data-lacak="ditemukan"', false)
            ->assertSee('Dalam perjalanan')
            ->assertSee('Gudang Bulog Gedebage')
            ->assertSee('Perum BULOG Kanwil Jawa Barat')
            ->assertSee('Dayeuhkolot')
            ->assertSee('Kab. Bandung')
            ->assertSeeInOrder(['Beras Medium', '2.500,5', 'kg']);
    }

    #[Test]
    public function resi_dicari_tanpa_peduli_huruf_kecil_dan_spasi(): void
    {
        $this->buatPengiriman();

        $this->get(route('lacak.index', ['resi' => '  krm-2026-0001 ']))
            ->assertOk()
            ->assertSee('data-lacak="ditemukan"', false)
            ->assertSee('value="KRM-2026-0001"', false);
    }

    #[Test]
    public function resi_tidak_ditemukan_menampilkan_pesan_jelas(): void
    {
        $this->buatPengiriman();

        $this->get(route('lacak.index', ['resi' => 'KRM-2026-9999']))
            ->assertNotFound()
            ->assertSee('data-lacak="tidak-ditemukan"', false)
            ->assertSee('KRM-2026-9999')
            ->assertSee('tidak ditemukan')
            ->assertSee('Periksa kembali penulisan nomor resi')
            ->assertDontSee('Gudang Bulog Gedebage');
    }

    #[Test]
    public function format_resi_aneh_ditolak_tanpa_query_berbahaya(): void
    {
        foreach (["' OR 1=1 --", '<script>alert(1)</script>', str_repeat('A', 60), 'K'] as $resi) {
            $this->get(route('lacak.index', ['resi' => $resi]))
                ->assertStatus(422)
                ->assertSee('data-lacak="format-salah"', false)
                ->assertDontSee('<script>alert(1)</script>', false);
        }
    }

    #[Test]
    public function status_pengiriman_ditampilkan_sesuai_label(): void
    {
        foreach ([
            Pengiriman::STATUS_DISETUJUI => 'Siap berangkat',
            Pengiriman::STATUS_TIBA => 'Tiba di tujuan',
            Pengiriman::STATUS_SELESAI => 'Selesai diterima',
        ] as $status => $label) {
            $this->buatPengiriman($status, 'KRM-'.$status);
            $this->get(route('lacak.index', ['resi' => 'KRM-'.$status]))->assertOk()->assertSee($label);
        }
    }

    #[Test]
    public function pengiriman_dibatalkan_diberi_keterangan_tanpa_alasan_internal(): void
    {
        $pengiriman = $this->buatPengiriman(Pengiriman::STATUS_DIBATALKAN);
        $pengiriman->update(['alasan_batal' => 'Dibatalkan oleh Budi karena salah input']);

        $this->get(route('lacak.index', ['resi' => 'KRM-2026-0001']))
            ->assertOk()
            ->assertSee('Dibatalkan')
            ->assertSee('Pengiriman ini dibatalkan.')
            ->assertDontSee('salah input');
    }

    #[Test]
    public function pencarian_resi_dibatasi_per_ip(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->get(route('lacak.index', ['resi' => 'KRM-X-'.$i]));
        }

        $this->get(route('lacak.index', ['resi' => 'KRM-X-31']))->assertStatus(429);
    }

    #[Test]
    public function beranda_menautkan_halaman_lacak(): void
    {
        $this->get('/')->assertOk()->assertSee('href="'.route('lacak.index').'"', false);
    }

    #[Test]
    public function detail_pengiriman_panel_menautkan_halaman_lacak_publik(): void
    {
        $pengiriman = $this->buatPengiriman();

        $this->actingAs($this->petugas)
            ->get(route('panel.instansi.pengiriman.show', $pengiriman))
            ->assertOk()
            ->assertSee(route('lacak.index', ['resi' => 'KRM-2026-0001']), false);
    }
}
