<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * GET /api/health: veritabanı ve cache ayakta mı? 200 ya da 503.
 * Gizli bilgi dönmez. Konteynerin canlılık kontrolü için /up kullanılır
 * (veritabanına bakmaz), bu uç izleme (uptime) servisi içindir.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->probe('database', fn () => DB::select('select 1')),
            'cache' => $this->probe('cache', function () {
                Cache::put('health_probe', 1, 10);

                return Cache::get('health_probe') === 1;
            }),
        ];

        $ok = ! in_array(false, $checks, true);

        return response()->json([
            'status' => $ok ? 'ok' : 'fail',
            'checks' => $checks,
            'time' => now()->toIso8601String(),
        ], $ok ? 200 : 503);
    }

    private function probe(string $name, callable $probe): bool
    {
        try {
            return $probe() !== false;
        } catch (Throwable $e) {
            Log::warning("Health check failed: {$name}", ['error' => $e->getMessage()]);

            return false;
        }
    }
}
