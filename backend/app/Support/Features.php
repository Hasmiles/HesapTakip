<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Özellik anahtarları (feature flag / kill switch).
 *
 * Varsayılanlar config/features.php'de. Çalışırken değiştirmek için
 * `php artisan feature:off reports` gibi komutlar cache'e bir geçersiz kılma yazar;
 * `feature:on` / `feature:off` deploy gerektirmez, hemen etkili olur.
 */
class Features
{
    public const CACHE_KEY = 'features:overrides';

    /** @return array<string, bool> Tüm anahtarlar ve şu anki değerleri */
    public static function all(): array
    {
        $overrides = self::overrides();

        return collect(config('features', []))
            ->mapWithKeys(fn ($flag, string $name) => [
                $name => (bool) ($overrides[$name] ?? $flag['default'] ?? false),
            ])
            ->all();
    }

    public static function enabled(string $name): bool
    {
        return self::all()[$name] ?? false;
    }

    public static function exists(string $name): bool
    {
        return array_key_exists($name, config('features', []));
    }

    public static function set(string $name, bool $enabled): void
    {
        Cache::forever(self::CACHE_KEY, array_replace(self::overrides(), [$name => $enabled]));
    }

    /** Geçersiz kılmayı kaldırır, config'deki varsayılana döner. */
    public static function reset(string $name): void
    {
        $overrides = self::overrides();
        unset($overrides[$name]);
        Cache::forever(self::CACHE_KEY, $overrides);
    }

    /** @return array<string, bool> */
    public static function overrides(): array
    {
        return (array) Cache::get(self::CACHE_KEY, []);
    }

    /** @return array<string, bool> Herkese açık /api/features yanıtı */
    public static function public(): array
    {
        return collect(self::all())
            ->filter(fn ($value, string $name) => config("features.{$name}.public", false))
            ->all();
    }
}
