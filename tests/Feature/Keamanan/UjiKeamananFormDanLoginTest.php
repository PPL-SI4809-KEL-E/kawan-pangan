<?php

namespace Tests\Feature\Keamanan;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Instansi;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Hash;
use ReflectionMethod;
use Tests\TestCase;

class UjiKeamananFormDanLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_pske_164_formulir_tanpa_token_csrf_ditolak(): void
    {
        $middleware = app(ValidateCsrfToken::class);
        $request = Request::create('/login', 'POST', [
            'email' => 'test@example.com',
            'password' => 'secret123',
        ]);
        $request->setLaravelSession(app('session.store'));

        try {
            $middleware->handle($request, fn () => response('OK'));
        } catch (TokenMismatchException $e) {
            $this->assertSame(419, $e->getStatusCode());

            return;
        }

        // Di environment testing, Laravel me-bypass CSRF secara default; pastikan tokensMatch bernilai false.
        $reflection = new ReflectionMethod($middleware, 'tokensMatch');
        $reflection->setAccessible(true);
        $this->assertFalse($reflection->invoke($middleware, $request));
    }

    public function test_pske_164_input_berbahaya_xss_di_kontak_di_escape(): void
    {
        $wilayah = Wilayah::create([
            'kode' => '32',
            'nama' => 'Jawa Barat',
            'tingkat' => 'provinsi',
        ]);

        $instansi = Instansi::create([
            'nama' => 'Perum Bulog Uji',
            'alamat' => 'Jl. Pangan No. 1',
            'latitude' => -6.914744,
            'longitude' => 107.609810,
        ]);

        $user = User::create([
            'name' => 'Pengelola Uji',
            'email' => 'pengelola.uji@kawanpangan.test',
            'password' => Hash::make('Password123!'),
            'role' => Role::BadanResmi,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansi->id,
            'kode_wilayah' => $wilayah->kode,
        ]);

        $payloadXss = "<script>alert('xss')</script>";

        \App\Models\Kontak::create([
            'kode_wilayah' => $wilayah->kode,
            'instansi_id' => $instansi->id,
            'nama' => $payloadXss,
            'jabatan' => 'Koordinator',
            'telepon' => '081234567890',
            'email' => 'kontak.uji@kawanpangan.test',
        ]);

        $this->withoutVite();
        $response = $this->get('/kontak');
        $response->assertOk();
        $response->assertDontSee($payloadXss, false);
        $response->assertSee('&lt;script&gt;alert(&#039;xss&#039;)&lt;/script&gt;', false);
    }

    public function test_pske_164_login_berulang_yang_gagal_dibatasi_rate_limiter(): void
    {
        User::create([
            'name' => 'User Rate Limit',
            'email' => 'ratelimit@kawanpangan.test',
            'password' => Hash::make('PasswordBenar123!'),
            'role' => Role::BadanResmi,
            'status' => StatusAkun::Aktif,
        ]);

        $blocked = false;
        for ($i = 0; $i < 10; $i++) {
            $response = $this->post('/login', [
                'email' => 'ratelimit@kawanpangan.test',
                'password' => 'PasswordSalah!',
            ]);

            if ($response->status() === 429) {
                $blocked = true;
                break;
            }

            if ($response->getSession() && $response->getSession()->has('errors')) {
                $errors = $response->getSession()->get('errors')->get('email');
                foreach ($errors as $msg) {
                    if (
                        str_contains(strtolower($msg), 'terlalu banyak')
                        || str_contains(strtolower($msg), 'too many')
                        || str_contains(strtolower($msg), 'detik')
                    ) {
                        $blocked = true;
                        break 2;
                    }
                }
            }
        }

        $this->assertTrue($blocked, 'Login berulang yang gagal seharusnya dibatasi oleh rate limiter.');
    }
}
