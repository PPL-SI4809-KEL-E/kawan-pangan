<?php

namespace Tests\Feature\Keamanan;

use App\Http\Middleware\HeaderKeamanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/**
 * Pengujian header keamanan HTTP (anti-clickjacking, HSTS, nosniff, Referrer-Policy).
 */
class HeaderKeamananTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    #[Test]
    public function halaman_publik_dan_masuk_mengirim_header_keamanan_tanpa_memblokir_leaflet_atau_font_google(): void
    {
        foreach (['/', '/login', '/registrasi'] as $url) {
            $response = $this->get($url);
            $response->assertOk();
            $this->assertHeaderKeamananDasar($response);
            $response->assertHeaderMissing('Strict-Transport-Security');
        }

        // Reproduksi persis langkah QA: HEAD /login (curl -I /login)
        $headLogin = $this->call('HEAD', '/login');
        $headLogin->assertOk();
        $this->assertHeaderKeamananDasar($headLogin);

        // Pastikan beranda tetap memuat Leaflet dan font Google serta CSP hanya membatasi frame-ancestors
        $beranda = $this->get('/');
        $beranda->assertSee('fonts.googleapis.com', false);
        $beranda->assertSee('unpkg.com/leaflet', false);
        $this->assertSame("frame-ancestors 'none'", $beranda->headers->get('Content-Security-Policy'));
    }

    #[Test]
    public function halaman_admin_termasuk_redirect_dan_403_tetap_mengirim_header_keamanan(): void
    {
        // Tamu ke /admin (302 redirect ke /login)
        $tamu = $this->get('/admin');
        $tamu->assertRedirect(route('login'));
        $this->assertHeaderKeamananDasar($tamu);

        // Non-superadmin ke /admin (403 Forbidden)
        $kepalaWilayah = User::factory()->kepalaWilayah()->create();
        $ditolak = $this->actingAs($kepalaWilayah)->get('/admin');
        $ditolak->assertForbidden();
        $this->assertHeaderKeamananDasar($ditolak);

        // Superadmin aktif ke /admin (200 OK)
        $superadmin = User::factory()->superadmin()->create();
        $sukses = $this->actingAs($superadmin)->get('/admin');
        $sukses->assertOk();
        $this->assertHeaderKeamananDasar($sukses);
    }

    #[Test]
    public function hsts_hanya_dikirim_di_production_melalui_https(): void
    {
        // Non-production walau HTTPS -> HSTS tidak boleh dikirim
        $nonProdHttps = $this->get('https://si4809-kawan-pangan.laravel.cloud/login');
        $nonProdHttps->assertOk();
        $nonProdHttps->assertHeaderMissing('Strict-Transport-Security');

        $envAsli = $this->app['env'];

        try {
            $this->app['env'] = 'production';

            // Production tetapi HTTP biasa -> HSTS tidak boleh dikirim
            $prodHttp = $this->get('http://si4809-kawan-pangan.laravel.cloud/login');
            $prodHttp->assertOk();
            $prodHttp->assertHeaderMissing('Strict-Transport-Security');

            // Production dengan HTTPS -> HSTS wajib dikirim
            $prodHttps = $this->get('https://si4809-kawan-pangan.laravel.cloud/login');
            $prodHttps->assertOk();
            $this->assertHeaderKeamananDasar($prodHttps);
            $prodHttps->assertHeader('Strict-Transport-Security', HeaderKeamanan::HSTS_VALUE);
        } finally {
            $this->app['env'] = $envAsli;
        }
    }

    #[Test]
    public function respons_streamed_tetap_mendapat_header_keamanan_tanpa_galat(): void
    {
        Route::middleware('web')->get('/test/pske-99-stream', function () {
            return new StreamedResponse(function () {
                echo 'isi-berkas';
            }, 200, ['Content-Type' => 'text/plain']);
        });

        $response = $this->get('/test/pske-99-stream');
        $response->assertOk();
        $this->assertHeaderKeamananDasar($response);
    }

    private function assertHeaderKeamananDasar($response): void
    {
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Content-Security-Policy', "frame-ancestors 'none'");
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}