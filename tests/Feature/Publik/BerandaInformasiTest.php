<?php

namespace Tests\Feature\Publik;

use App\Models\Artikel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-26 · Beranda menampilkan peta ringkas dan informasi terbaru (PSKE-151).
 */
class BerandaInformasiTest extends TestCase
{
    use RefreshDatabase;

    public function test_beranda_menampilkan_peta_dan_tiga_artikel_terbaru(): void
    {
        $penulis = User::factory()->create();
        foreach (range(1, 4) as $urutan) {
            $this->artikel($penulis, "Informasi ke-{$urutan}", $urutan);
        }

        $this->get('/')
            ->assertOk()
            ->assertSee('id="map"', false)
            ->assertSeeInOrder(['Informasi ke-4', 'Informasi ke-3', 'Informasi ke-2'])
            ->assertDontSee('Informasi ke-1')
            ->assertSee(route('artikel.show', Artikel::where('judul', 'Informasi ke-4')->first()), false);
    }

    public function test_artikel_draf_tidak_tampil_dan_isi_di_escape(): void
    {
        $penulis = User::factory()->create();
        $this->artikel($penulis, 'Draf rahasia', 1, false);
        $this->artikel($penulis, 'Artikel <b>terbit</b>', 2);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Draf rahasia')
            ->assertSee('Artikel &lt;b&gt;terbit&lt;/b&gt;', false)
            ->assertDontSee('Artikel <b>terbit</b>', false);
    }

    public function test_beranda_tanpa_artikel_menampilkan_keterangan_dan_pintasan_kontak(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Belum ada informasi yang diterbitkan.')
            ->assertSee('Cari kontak daerah')
            ->assertSee(route('kontak.index'), false);
    }

    private function artikel(User $penulis, string $judul, int $hari, bool $terbit = true): void
    {
        Artikel::create([
            'penulis_id' => $penulis->id,
            'judul' => $judul,
            'isi' => 'Isi singkat.',
            'terbit' => $terbit,
            'diterbitkan_pada' => $terbit ? now()->startOfMonth()->subMonth()->addDays($hari) : null,
        ]);
    }
}
