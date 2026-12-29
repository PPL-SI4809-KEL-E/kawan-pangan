<?php

namespace Tests\Feature\Keamanan;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PSKE-141 · Halaman error kustom Design System v3 (403, 404, 419, 429, 500).
 */
class HalamanErrorTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function halaman_403_menampilkan_desain_v3_dan_tautan_panel_pengguna(): void
    {
        $kepalaWilayah = User::factory()->kepalaWilayah('32.04.12')->create();

        $this->actingAs($kepalaWilayah)
            ->get('/admin')
            ->assertForbidden()
            ->assertSee('Halaman ini di luar penugasan Anda')
            ->assertSee('Kode 403')
            ->assertSee('state-kritis')
            ->assertSee('Kembali ke panel saya')
            ->assertSee(url('/panel/wilayah'), false);
    }

    #[Test]
    public function halaman_404_menampilkan_desain_v3_dan_tautan_beranda(): void
    {
        $this->get('/halaman-yang-tidak-pernah-ada-pske-141')
            ->assertNotFound()
            ->assertSee('Halaman tidak ditemukan')
            ->assertSee('Kode 404')
            ->assertSee('state-info')
            ->assertSee('Kembali ke beranda');
    }

    #[Test]
    public function halaman_419_429_dan_500_terender_rapi_dengan_komponen_state(): void
    {
        $this->view('errors.419')
            ->assertSee('Sesi halaman sudah kedaluwarsa')
            ->assertSee('Kode 419')
            ->assertSee('Masuk ulang')
            ->assertDontSee('Kembali ke halaman sebelumnya');

        $this->view('errors.429')
            ->assertSee('Terlalu banyak percobaan')
            ->assertSee('Kode 429');

        $this->view('errors.500')
            ->assertSee('Terjadi gangguan di server')
            ->assertSee('Kode 500');
    }

    #[Test]
    public function halaman_419_untuk_pengguna_masuk_tetap_menampilkan_tombol_kembali_ke_halaman_sebelumnya(): void
    {
        $kepalaWilayah = User::factory()->kepalaWilayah('32.04.12')->create();

        $this->actingAs($kepalaWilayah)
            ->view('errors.419')
            ->assertSee('Kembali ke panel saya')
            ->assertSee(url('/panel/wilayah'), false)
            ->assertSee('Kembali ke halaman sebelumnya')
            ->assertDontSee('Masuk ulang');
    }

    #[Test]
    public function kiriman_yang_melebihi_batas_server_menampilkan_halaman_413(): void
    {
        $this->call('POST', '/login', server: ['CONTENT_LENGTH' => 10 ** 12])
            ->assertStatus(413)
            ->assertSee('Unggahan terlalu besar')
            ->assertSee('100 MB');
    }
}
