<?php

/*
|--------------------------------------------------------------------------
| Admin Panel Connection
|--------------------------------------------------------------------------
| The central admin panel talks to this app through /api/internal/admin/*.
| Every request is HMAC-signed with this secret (see VerifyAdminSignature).
| No default on purpose: an unset secret must fail closed.
*/

return [
    'secret' => env('ADMIN_API_SECRET'),

    // Max clock drift between panel and app, in seconds
    'max_skew' => (int) env('ADMIN_API_MAX_SKEW', 300),

    // Proxies whose X-Forwarded-For header is trusted for the real client IP
    // (behind Cloudflare/Traefik in production: "*" or a comma-separated list). Empty = none.
    'trusted_proxies' => env('TRUSTED_PROXIES'),
];
