<?php

namespace App\Providers;

use App\Models\Gudang;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Policies\GudangPolicy;
use App\Policies\LaporanPolicy;
use App\Policies\PengirimanPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        /*
         * Registrasi policy otorisasi wilayah, instansi, dan penugasan (PBI-07 / PSKE-18).
         */
        Gate::policy(Laporan::class, LaporanPolicy::class);
        Gate::policy(Gudang::class, GudangPolicy::class);
        Gate::policy(Stok::class, GudangPolicy::class);
        Gate::policy(Pengiriman::class, PengirimanPolicy::class);

        /*
         * Pembatasan laju permintaan API peta choropleth per IP (PSKE-69)
         * agar endpoint publik aman dari scraping/banjir request namun tetap lega untuk drill-down,
         * termasuk saat satu kelas atau kantor memakai alamat IP yang sama.
         */
        RateLimiter::for('peta', function (Request $request) {
            return Limit::perMinute(300)->by($request->ip());
        });

        /*
         * PSKE-143 · Pembatasan lacak resi publik per IP supaya nomor resi
         * tidak bisa ditebak beruntun. 30 pencarian per menit cukup untuk warga.
         */
        RateLimiter::for('lacak', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });

        /**
         * PSKE-98 · Pembatasan percobaan login per IP untuk mencegah password spraying.
         * Maksimal 20 percobaan per menit per alamat IP.
         */
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip());
        });

        /**
         * PSKE-100 · Pembatasan pendaftaran akun per IP untuk mencegah flooding registrasi.
         * Maksimal 10 pendaftaran per menit per alamat IP.
         */
        RateLimiter::for('registrasi', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });
    }
}
