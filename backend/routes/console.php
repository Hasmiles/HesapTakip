<?php

use App\Support\Features;
use App\Support\ProductionEnv;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Canlı ortam ayar kontrolü. Deploy sonrası komuta eklenebilir:
|   php artisan hesap:check-env && php artisan migrate --force && php artisan optimize
*/
Artisan::command('hesap:check-env', function () {
    $problems = ProductionEnv::problems();

    if ($problems === []) {
        $this->info('Canlı ortam ayarları tamam.');

        return 0;
    }

    foreach ($problems as $problem) {
        $this->error($problem);
    }

    return 1;
})->purpose('Canlı ortam için gerekli .env ayarlarını kontrol eder');

/*
| Özellik anahtarları (bkz. config/features.php).
*/
Artisan::command('feature:list', function () {
    $overrides = Features::overrides();

    $this->table(['Özellik', 'Durum', 'Kaynak'], collect(Features::all())->map(fn (bool $on, string $name) => [
        $name,
        $on ? 'açık' : 'KAPALI',
        array_key_exists($name, $overrides) ? 'elle (cache)' : 'varsayılan (config)',
    ])->values()->all());
})->purpose('Özellik anahtarlarını listeler');

foreach (['on' => true, 'off' => false] as $verb => $value) {
    Artisan::command("feature:{$verb} {name}", function (string $name) use ($value) {
        if (! Features::exists($name)) {
            $this->error("Bilinmeyen özellik: {$name}. Liste: php artisan feature:list");

            return 1;
        }

        Features::set($name, $value);
        $this->info("{$name} " . ($value ? 'açıldı.' : 'kapatıldı.'));

        return 0;
    })->purpose($value ? 'Bir özelliği açar' : 'Bir özelliği kapatır (kill switch)');
}

Artisan::command('feature:reset {name}', function (string $name) {
    Features::reset($name);
    $this->info("{$name} varsayılan değerine döndü.");
})->purpose('Elle verilen açık/kapalı değerini kaldırır');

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

// Süresi dolmuş giriş token'larını temizle (bkz. SANCTUM_TOKEN_EXPIRATION).
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('04:00');
