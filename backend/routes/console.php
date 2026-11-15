<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Zamanlanmış görevler. Çalışması için:
|   - localde:  php artisan schedule:work
|   - sunucuda: her dakika `php artisan schedule:run` (cron)
*/

// Her gece 03:00'te veritabanı yedeği.
Schedule::command('hesap:backup')->dailyAt('03:00')->withoutOverlapping();

// Her gece 03:30'da bakiyeleri kontrol et (sadece raporlar, düzeltmez).
Schedule::command('hesap:recalc-balances')->dailyAt('03:30')
    ->appendOutputTo(storage_path('logs/bakiye-kontrol.log'));
