<?php

namespace App\Http\Middleware;

use App\Support\AdminGuardState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the admin panel's IP blocks and maintenance mode to public API routes.
 * Internal routes (Node server, admin panel) are never blocked.
 */
class AdminGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/internal/*')) {
            return $next($request);
        }

        if (AdminGuardState::isBlocked($request->ip())) {
            return response()->json([
                'success' => false,
                'blocked' => true,
                'message' => 'Bu ağdan erişim geçici olarak engellendi.',
            ], 403);
        }

        $maintenance = AdminGuardState::maintenance();
        if (!empty($maintenance['enabled'])) {
            return response()->json([
                'success' => false,
                'maintenance' => true,
                'message' => $maintenance['message'] ?: 'Kısa bir bakım çalışması yapıyoruz, birazdan geri döneceğiz.',
            ], 503, ['Retry-After' => '300']);
        }

        return $next($request);
    }
}
