<?php

/*
|--------------------------------------------------------------------------
| CORS
|--------------------------------------------------------------------------
| Mobil uygulama (Android/iOS) tarayıcı değildir, Origin göndermez; CORS onu
| etkilemez. CORS sadece Expo'nun web derlemesi için gerekir:
|   FRONTEND_URL=https://hesap.domain.com  (virgülle birden fazla adres verilebilir)
|
| FRONTEND_URL boşsa: localde her yere izin verilir (expo start --web rahat çalışsın),
| canlıda hiçbir tarayıcı kaynağına izin verilmez.
*/

$origins = array_values(array_filter(array_map('trim', explode(',', (string) env('FRONTEND_URL', '')))));

if ($origins === [] && env('APP_ENV', 'production') === 'local') {
    $origins = ['*'];
}

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $origins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['X-Request-Id', 'Retry-After'],

    'max_age' => 600,

    'supports_credentials' => false,

];
