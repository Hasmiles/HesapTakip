<?php

namespace App\Http\Middleware;

use App\Support\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kullanım: ->middleware('feature:reports'). Anahtar kapalıysa 503 döner.
 */
class EnsureFeatureEnabled
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (! Features::enabled($feature)) {
            return response()->json([
                'message' => 'Bu özellik geçici olarak kapalı. Lütfen daha sonra tekrar deneyin.',
                'feature' => $feature,
            ], 503);
        }

        return $next($request);
    }
}
