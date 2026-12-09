<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Her isteğe bir X-Request-Id verir (gelen geçerliyse aynısı kullanılır).
 * Kimlik loglara eklenir ve yanıtta geri döner; hata bildiriminde bu kimlikle log aranır.
 */
class RequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) $request->headers->get('X-Request-Id', '');

        if (! preg_match('/^[A-Za-z0-9._-]{8,128}$/', $id)) {
            $id = (string) Str::uuid();
        }

        $request->headers->set('X-Request-Id', $id);
        $request->attributes->set('request_id', $id);
        Log::shareContext(['request_id' => $id]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);

        return $response;
    }
}
