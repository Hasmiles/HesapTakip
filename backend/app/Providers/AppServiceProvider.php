<?php

namespace App\Providers;

use App\Support\ProductionEnv;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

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
        \App\Models\Debt::observe(\App\Observers\DebtObserver::class);
        \App\Models\Payment::observe(\App\Observers\PaymentObserver::class);
        \App\Models\MaterialTransaction::observe(\App\Observers\MaterialTransactionObserver::class);

        // Cloudflare/Traefik arkasında gerçek istemci IP'si (TRUSTED_PROXIES, canlıda *).
        $proxies = config('admin_api.trusted_proxies');
        if ($proxies) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        $this->validateProductionEnv();
        $this->configureRateLimits();
    }

    /**
     * Canlıda (ve staging'de) eksik/hatalı ayarla istek kabul edilmez (500 + log). Sadece HTTP
     * isteklerinde çalışır; docker build'deki artisan komutları (package:discover,
     * config:cache) .env olmadan da çalışabilsin diye konsolda atlanır.
     * Konsoldan kontrol: php artisan hesap:check-env
     */
    private function validateProductionEnv(): void
    {
        if (! $this->app->environment(['production', 'staging']) || $this->app->runningInConsole()) {
            return;
        }

        $problems = ProductionEnv::problems();

        if ($problems !== []) {
            throw new RuntimeException('Canlı ortam ayarları eksik: ' . implode(' ', $problems));
        }
    }

    private function configureRateLimits(): void
    {
        // Giriş denemesi: kullanıcı adı + IP başına dakikada 5; ayrıca IP başına
        // dakikada 20 (farklı kullanıcı adları denenerek yapılan saldırıya karşı).
        RateLimiter::for('login', function (Request $request) {
            $username = mb_strtolower(trim((string) $request->input('username')), 'UTF-8');
            $response = fn (Request $request, array $headers) => response()->json([
                'message' => 'Çok fazla giriş denemesi. Lütfen bir dakika sonra tekrar deneyin.',
            ], 429, $headers);

            return [
                Limit::perMinute(5)->by('login:' . $username . '|' . $request->ip())->response($response),
                Limit::perMinute(20)->by('login-ip:' . $request->ip())->response($response),
            ];
        });

        // Genel API: kullanıcı (yoksa IP) başına dakikada 120. 429 yanıtı
        // bootstrap/app.php'deki merkezi hata işleyiciden gelir (Retry-After ile).
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ? 'user:' . $request->user()->id : 'ip:' . $request->ip());
        });
    }
}
