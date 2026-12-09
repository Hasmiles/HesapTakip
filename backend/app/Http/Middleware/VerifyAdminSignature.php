<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifies requests from the central admin panel.
 *
 * Signature = hex(HMAC-SHA256(secret, "{timestamp}\n{nonce}\n{METHOD}\n{request-uri}\n{sha256(body)}"))
 * sent as X-Admin-Timestamp / X-Admin-Nonce / X-Admin-Signature.
 * Old timestamps and reused nonces are rejected, so a captured request cannot be replayed.
 */
class VerifyAdminSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('admin_api.secret');

        if ($secret === '') {
            return $this->deny('Admin API secret is not configured.', 503);
        }

        $timestamp = (string) $request->header('X-Admin-Timestamp', '');
        $nonce = (string) $request->header('X-Admin-Nonce', '');
        $signature = (string) $request->header('X-Admin-Signature', '');

        if (!ctype_digit($timestamp) || !preg_match('/^[a-f0-9]{32,64}$/', $nonce) || $signature === '') {
            return $this->deny('Missing admin signature headers.');
        }

        if (abs(time() - (int) $timestamp) > (int) config('admin_api.max_skew', 300)) {
            return $this->deny('Admin request expired.');
        }

        $payload = implode("\n", [
            $timestamp,
            $nonce,
            strtoupper($request->method()),
            $request->getRequestUri(),
            hash('sha256', $request->getContent()),
        ]);

        if (!hash_equals(hash_hmac('sha256', $payload, $secret), $signature)) {
            return $this->deny('Invalid admin signature.');
        }

        // Each nonce is accepted once within the allowed time window
        $window = (int) config('admin_api.max_skew', 300) * 2;
        if (!Cache::add('admin_api_nonce:' . $nonce, 1, $window)) {
            return $this->deny('Admin request already used.');
        }

        return $next($request);
    }

    private function deny(string $message, int $status = 401): Response
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
