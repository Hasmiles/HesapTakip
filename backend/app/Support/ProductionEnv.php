<?php

namespace App\Support;

/**
 * Canlı ortamda olmazsa olmaz ayarları kontrol eder.
 *
 * Sadece anahtar adları döner, değerler asla yazılmaz (loglara sızmasın).
 * AppServiceProvider bunu yalnızca HTTP isteklerinde çalıştırır; artisan
 * (docker build'deki package:discover, config:cache vb.) etkilenmez.
 * Elle kontrol: `php artisan hesap:check-env`.
 */
class ProductionEnv
{
    /** @return list<string> Eksik ya da hatalı ayarların açıklaması */
    public static function problems(): array
    {
        $problems = [];

        $key = (string) config('app.key');
        if ($key === '') {
            $problems[] = 'APP_KEY boş (php artisan key:generate --show ile üret).';
        }

        if (config('app.debug')) {
            $problems[] = 'APP_DEBUG=false olmalı.';
        }

        if (! str_starts_with((string) config('app.url'), 'https://')) {
            $problems[] = 'APP_URL https:// ile başlamalı.';
        }

        $connection = (string) config('database.default');
        $db = (array) config("database.connections.{$connection}", []);

        if (! in_array($db['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            $problems[] = 'DB_CONNECTION=mysql olmalı.';
        } elseif (empty($db['url'])) {
            foreach (['host' => 'DB_HOST', 'database' => 'DB_DATABASE', 'username' => 'DB_USERNAME', 'password' => 'DB_PASSWORD'] as $field => $env) {
                if (blank($db[$field] ?? null)) {
                    $problems[] = "{$env} boş.";
                }
            }
            if (($db['username'] ?? null) === 'root') {
                $problems[] = 'DB_USERNAME root olmamalı, uygulamaya ayrı kullanıcı aç.';
            }
        }

        if (strlen((string) config('admin_api.secret')) < 32) {
            $problems[] = 'ADMIN_API_SECRET boş ya da çok kısa (en az 32 karakter).';
        }

        if (config('app.timezone') !== 'Europe/Istanbul') {
            $problems[] = 'APP_TIMEZONE=Europe/Istanbul olmalı (kasa ve "bugün" hesapları).';
        }

        return $problems;
    }
}
