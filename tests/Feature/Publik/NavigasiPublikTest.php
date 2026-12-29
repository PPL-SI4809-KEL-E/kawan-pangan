<?php

namespace Tests\Feature\Publik;

use App\Models\Artikel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PSKE-167 · Menu di HP dan footer harus ada di semua halaman publik.
 */
class NavigasiPublikTest extends TestCase
{
    use RefreshDatabase;

    public function test_semua_halaman_publik_punya_menu_hp_dan_footer(): void
    {
        $artikel = Artikel::create([
            'penulis_id' => User::factory()->create()->id,
            'judul' => 'Panduan menyimpan beras',
            'isi' => 'Isi singkat.',
            'terbit' => true,
            'diterbitkan_pada' => now(),
        ]);

        $halaman = [
            '/' => url('/'),
            route('lacak.index') => route('lacak.index'),
            route('artikel.index') => route('artikel.index'),
            route('artikel.show', $artikel) => route('artikel.index'),
            route('kontak.index') => route('kontak.index'),
        ];

        foreach ($halaman as $alamat => $aktif) {
            $isi = $this->get($alamat)->assertOk()->assertSee('<footer class="pub-foot">', false)->getContent();

            $this->assertSame(1, preg_match('/<details class="pub-menu".*?<\/details>/s', $isi, $menu), "Menu HP di {$alamat}");
            foreach ([url('/'), route('lacak.index'), route('artikel.index'), route('kontak.index')] as $tujuan) {
                $this->assertStringContainsString('href="'.$tujuan.'"', $menu[0], "Tautan {$tujuan} di {$alamat}");
            }
            $this->assertStringContainsString('href="'.$aktif.'" aria-current="page"', $menu[0], "Penanda aktif di {$alamat}");
            $this->assertSame(1, substr_count($menu[0], 'aria-current'), "Penanda aktif di {$alamat}");
        }
    }

    public function test_animasi_logo_hanya_ada_di_beranda(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('<div class="pembuka" id="pembuka" aria-hidden="true">', false)
            ->assertSee('Pangan untuk kita semua');

        foreach (['lacak.index', 'artikel.index', 'kontak.index', 'login'] as $rute) {
            $this->get(route($rute))->assertOk()->assertDontSee('id="pembuka"', false);
        }
    }
}
