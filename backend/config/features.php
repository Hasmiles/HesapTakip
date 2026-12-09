<?php

/*
|--------------------------------------------------------------------------
| Özellik anahtarları (feature flag / kill switch)
|--------------------------------------------------------------------------
| `default`: config'deki varsayılan (env ile değiştirilebilir).
| `public`:  GET /api/features yanıtında görünsün mü (mobil uygulama butonu gizleyebilir).
|
| Çalışırken değiştirmek için deploy gerekmez:
|   php artisan feature:list
|   php artisan feature:off reports
|   php artisan feature:on reports
|   php artisan feature:reset reports   (varsayılana dön)
|
| Sunucu tarafında `feature:<ad>` middleware'i ile zorlanır (bkz. routes/api.php).
*/

return [
    // Aylık rapor, PDF/CSV indirme. PDF üretimi ağır ve tüm işletme verisini dışarı verir.
    'reports' => [
        'default' => (bool) env('FEATURE_REPORTS', true),
        'public' => true,
    ],

    // Adisyon ve tahsilat iptali. Bakiyeyi geri alır; bir sorun olursa kapatılabilir.
    'cancellations' => [
        'default' => (bool) env('FEATURE_CANCELLATIONS', true),
        'public' => true,
    ],

    // Malzeme carisi alım/ödeme kaydı. Tedarikçi bakiyesini değiştirir.
    'material_transactions' => [
        'default' => (bool) env('FEATURE_MATERIAL_TRANSACTIONS', true),
        'public' => true,
    ],
];
