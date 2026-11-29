<?php

namespace Tests\Feature\Registrasi;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * PSKE-100 · Pengujian pembatasan laju registrasi akun per IP (pencegahan flooding/pembajakan antrian).
 */
class RegistrasiRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('registrasi:127.0.0.1');
    }

    public function test_registrasi_dibatasi_maksimal_10_kali_per_menit_dari_satu_ip(): void
    {
        $ip = '192.168.2.100';
        RateLimiter::clear("registrasi:{$ip}");

        // Lakukan 10 request registrasi dari IP yang sama
        for ($i = 1; $i <= 10; $i++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->post('/registrasi', [
                    'email' => "pendaftar{$i}@kawanpangan.go.id",
                ]);

            $this->assertNotSame(429, $response->getStatusCode());
        }

        // Percobaan ke-11 dari IP yang sama harus ditolak dengan status 429 Too Many Requests
        $responseKe11 = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/registrasi', [
                'email' => 'pendaftar11@kawanpangan.go.id',
            ]);

        $responseKe11->assertStatus(429);
    }

    public function test_ip_berbeda_tidak_terdampak_oleh_limit_registrasi_ip_lain(): void
    {
        $ipBanjir = '192.168.2.200';
        $ipNormal = '192.168.2.201';

        RateLimiter::clear("registrasi:{$ipBanjir}");
        RateLimiter::clear("registrasi:{$ipNormal}");

        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ipBanjir])
                ->post('/registrasi', [
                    'email' => "spam{$i}@kawanpangan.go.id",
                ]);
        }

        // IP normal masih bisa mengirimkan request registrasi
        $responseNormal = $this->withServerVariables(['REMOTE_ADDR' => $ipNormal])
            ->post('/registrasi', [
                'email' => 'valid@kawanpangan.go.id',
            ]);

        $this->assertNotSame(429, $responseNormal->getStatusCode());
    }
}
