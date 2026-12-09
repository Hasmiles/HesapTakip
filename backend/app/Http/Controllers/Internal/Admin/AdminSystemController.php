<?php

namespace App\Http\Controllers\Internal\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminGuardState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Health report and guard sync for the central admin panel.
 * Same file in every project connected to the panel.
 */
class AdminSystemController extends Controller
{
    public function health(): JsonResponse
    {
        $dbOk = $this->check(fn () => DB::select('select 1'));
        $cacheOk = $this->check(function () {
            Cache::put('admin_health_probe', 1, 10);

            return Cache::get('admin_health_probe') === 1;
        });

        $count = fn (string $table) => $dbOk && Schema::hasTable($table) ? DB::table($table)->count() : null;
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        return response()->json([
            'success' => true,
            'data' => [
                'app' => config('app.name'),
                'env' => app()->environment(),
                'debug' => (bool) config('app.debug'),
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'timezone' => config('app.timezone'),
                'database' => ['ok' => $dbOk, 'driver' => config('database.default')],
                'cache' => ['ok' => $cacheOk, 'store' => config('cache.default')],
                'queue' => ['pending' => $count('jobs'), 'failed' => $count('failed_jobs')],
                'disk' => [
                    'free_gb' => $free ? round($free / 1073741824, 1) : null,
                    'used_percent' => $free && $total ? round(100 - $free / $total * 100) : null,
                ],
                'guard' => [
                    'active_blocks' => count(AdminGuardState::activeBlocks()),
                    'maintenance' => AdminGuardState::maintenance()['enabled'],
                    'synced_at' => AdminGuardState::get()['synced_at'],
                ],
                'time' => now()->toIso8601String(),
            ],
        ]);
    }

    public function guard(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => AdminGuardState::get()]);
    }

    /** The panel sends the complete state: every active block and the maintenance flag */
    public function syncGuard(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ip_blocks' => 'present|array|max:5000',
            'ip_blocks.*.ip' => ['required', 'string', 'max:64', function ($attr, $value, $fail) {
                if (!$this->isIpOrCidr($value)) {
                    $fail("{$value} is not a valid IP or CIDR range.");
                }
            }],
            'ip_blocks.*.expires_at' => 'nullable|date',
            'maintenance.enabled' => 'required|boolean',
            'maintenance.message' => 'nullable|string|max:500',
        ]);

        $state = AdminGuardState::put(
            $validated['ip_blocks'],
            (bool) $validated['maintenance']['enabled'],
            $validated['maintenance']['message'] ?? null,
        );

        return response()->json([
            'success' => true,
            'data' => [
                'active_blocks' => count(AdminGuardState::activeBlocks()),
                'maintenance' => $state['maintenance']['enabled'],
                'synced_at' => $state['synced_at'],
            ],
        ]);
    }

    /** Compact state for the realtime (Node) server, which polls it */
    public function nodeState(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'blocked' => AdminGuardState::activeBlocks(),
                'maintenance' => AdminGuardState::maintenance(),
            ],
        ]);
    }

    private function isIpOrCidr(string $value): bool
    {
        [$ip, $mask] = array_pad(explode('/', $value, 2), 2, null);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        if ($mask === null) {
            return true;
        }
        $max = str_contains($ip, ':') ? 128 : 32;

        return ctype_digit($mask) && (int) $mask >= 8 && (int) $mask <= $max && IpUtils::checkIp($ip, $value);
    }

    private function check(callable $probe): bool
    {
        try {
            return $probe() !== false;
        } catch (Throwable) {
            return false;
        }
    }
}
