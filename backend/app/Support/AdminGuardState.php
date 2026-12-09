<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * IP blocks and maintenance mode pushed by the admin panel.
 *
 * The panel always sends the complete state, so this app never has to merge anything.
 * Stored in the cache (no expiry); the panel re-sends it every few minutes, so a cache
 * clear only leaves the app unguarded until the next sync.
 */
class AdminGuardState
{
    public const CACHE_KEY = 'admin_guard_state';

    private static ?array $memo = null;

    public static function defaults(): array
    {
        return [
            'ip_blocks' => [],
            'maintenance' => ['enabled' => false, 'message' => null],
            'synced_at' => null,
        ];
    }

    public static function get(): array
    {
        return self::$memo ??= array_replace(self::defaults(), Cache::get(self::CACHE_KEY, []));
    }

    public static function put(array $ipBlocks, bool $maintenance, ?string $message): array
    {
        $state = [
            'ip_blocks' => array_values(array_map(fn (array $b) => [
                'ip' => (string) $b['ip'],
                'expires_at' => $b['expires_at'] ?? null,
            ], $ipBlocks)),
            'maintenance' => ['enabled' => $maintenance, 'message' => $message],
            'synced_at' => now()->toIso8601String(),
        ];

        Cache::forever(self::CACHE_KEY, $state);
        self::$memo = $state;

        return $state;
    }

    /** Blocks that have not expired yet (IP or CIDR strings) */
    public static function activeBlocks(): array
    {
        $now = now();

        return array_values(array_map(
            fn (array $b) => $b['ip'],
            array_filter(self::get()['ip_blocks'], fn (array $b) => empty($b['expires_at'])
                || Carbon::parse($b['expires_at'])->isAfter($now)),
        ));
    }

    public static function isBlocked(?string $ip): bool
    {
        if (!$ip) {
            return false;
        }
        $blocks = self::activeBlocks();

        return $blocks !== [] && IpUtils::checkIp($ip, $blocks);
    }

    public static function maintenance(): array
    {
        return self::get()['maintenance'];
    }

    /** For tests */
    public static function forget(): void
    {
        self::$memo = null;
    }
}
