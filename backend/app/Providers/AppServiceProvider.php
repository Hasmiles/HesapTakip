<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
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
        \App\Models\Debt::observe(\App\Observers\DebtObserver::class);
        \App\Models\Payment::observe(\App\Observers\PaymentObserver::class);
        \App\Models\MaterialTransaction::observe(\App\Observers\MaterialTransactionObserver::class);

        // Giriş denemesi: kullanıcı adı + IP başına dakikada 5.
        RateLimiter::for('login', function (Request $request) {
            $username = mb_strtolower((string) $request->input('username'), 'UTF-8');

            return Limit::perMinute(5)->by($username . '|' . $request->ip())->response(function () {
                return response()->json([
                    'message' => 'Çok fazla giriş denemesi. Lütfen bir dakika sonra tekrar deneyin.',
                ], 429);
            });
        });

        // Genel API: kullanıcı (yoksa IP) başına dakikada 120.
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });
    }
}
