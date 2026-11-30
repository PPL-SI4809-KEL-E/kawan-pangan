<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * PSKE-98 · Pengujian pembatasan laju login per IP (pencegahan password spraying).
 */
class LoginRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('login:127.0.0.1');
    }

    public function test_login_dibatasi_maksimal_20_kali_per_menit_dari_satu_ip(): void
    {
        $ip = '192.168.1.100';
        RateLimiter::clear("login:{$ip}");

        // Lakukan 20 percobaan login dengan email berbeda dari IP yang sama
        for ($i = 1; $i <= 20; $i++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->post('/login', [
                    'email' => "user{$i}@kawanpangan.go.id",
                    'password' => 'passwordSalah123',
                ]);

            $this->assertNotSame(429, $response->getStatusCode());
        }

        // Percobaan ke-21 dari IP yang sama harus ditolak dengan status 429 Too Many Requests
        $responseKe21 = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/login', [
                'email' => 'user21@kawanpangan.go.id',
                'password' => 'passwordSalah123',
            ]);

        $responseKe21->assertStatus(429);
    }

    public function test_ip_berbeda_tidak_terdampak_oleh_limit_ip_lain(): void
    {
        $ipPenyerang = '192.168.1.200';
        $ipPenggunaBaik = '192.168.1.201';

        RateLimiter::clear("login:{$ipPenyerang}");
        RateLimiter::clear("login:{$ipPenggunaBaik}");

        for ($i = 1; $i <= 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ipPenyerang])
                ->post('/login', [
                    'email' => "target{$i}@kawanpangan.go.id",
                    'password' => 'salah',
                ]);
        }

        // IP pengguna baik masih bisa mencoba login
        $responseBaik = $this->withServerVariables(['REMOTE_ADDR' => $ipPenggunaBaik])
            ->post('/login', [
                'email' => 'pengguna@kawanpangan.go.id',
                'password' => 'salah',
            ]);

        $this->assertNotSame(429, $responseBaik->getStatusCode());
    }
}
