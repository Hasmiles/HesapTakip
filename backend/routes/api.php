<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BillController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DayController;
use App\Http\Controllers\Api\DebtController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\GeneralPaymentController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\IncomeController;
use App\Http\Controllers\Api\MaterialController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SafeController;
use App\Http\Controllers\Api\UpcomingPaymentController;
use App\Http\Controllers\Internal\Admin\AdminStatsController;
use App\Http\Controllers\Internal\Admin\AdminSystemController;
use App\Http\Middleware\VerifyAdminSignature;
use App\Support\Features;
use Illuminate\Support\Facades\Route;

/*
| Merkezi admin paneli (HMAC imzalı istekler, bkz. VerifyAdminSignature).
*/
Route::prefix('internal/admin')->middleware([VerifyAdminSignature::class])->group(function () {
    Route::get('/health', [AdminSystemController::class, 'health']);
    Route::get('/guard', [AdminSystemController::class, 'guard']);
    Route::post('/guard', [AdminSystemController::class, 'syncGuard']);
    Route::get('/stats', AdminStatsController::class);
});

/*
| Herkese açık rotalar: giriş, sağlık, özellik anahtarları ve imzalı rapor indirme.
*/
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('throttle:api')->group(function () {
    Route::get('health', HealthController::class);
    Route::get('features', fn () => response()->json(Features::public()));
});

// Telefon raporu tarayıcıda açar; tarayıcı token taşımadığı için bu rota
// token yerine 10 dakikalık imzalı bağlantıyla korunur (bkz. reports/monthly/link).
Route::get('reports/monthly/download', [ReportController::class, 'download'])
    ->middleware(['signed', 'throttle:api', 'feature:reports'])
    ->name('reports.monthly.download');

/*
| Giriş gerektiren rotalar.
*/
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    // Oturum
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);

    // Özet
    Route::get('dashboard/stats', [DashboardController::class, 'getStats']);

    // Müşteriler
    Route::get('customers', [CustomerController::class, 'index']);
    Route::post('customers', [CustomerController::class, 'store']);
    Route::get('customers/{id}', [CustomerController::class, 'show']);
    Route::put('customers/{id}', [CustomerController::class, 'update']);
    Route::get('customers/{id}/history', [CustomerController::class, 'history']);
    Route::post('customers/{id}/archive', [CustomerController::class, 'archive']);
    Route::post('customers/{id}/unarchive', [CustomerController::class, 'unarchive']);

    // Adisyon ve tahsilat (iptal edilir, silinmez)
    Route::post('customers/{id}/debts', [DebtController::class, 'store']);
    Route::post('customers/{id}/debts/{debt}/cancel', [DebtController::class, 'cancel'])->middleware('feature:cancellations');
    Route::post('customers/{id}/payments', [PaymentController::class, 'store']);
    Route::post('customers/{id}/payments/{payment}/cancel', [PaymentController::class, 'cancel'])->middleware('feature:cancellations');

    // Ürünler
    Route::get('products', [ProductController::class, 'index']);
    Route::post('products', [ProductController::class, 'store']);
    Route::put('products/{id}', [ProductController::class, 'update']);
    Route::delete('products/{id}', [ProductController::class, 'destroy']);

    // Giderler
    Route::get('expenses', [ExpenseController::class, 'index']);
    Route::post('expenses', [ExpenseController::class, 'store']);
    Route::delete('expenses/{id}', [ExpenseController::class, 'destroy']);

    // Günün defteri: peşin satış, özet, günü kapatma
    Route::post('sales', [DayController::class, 'sale']);
    Route::get('day', [DayController::class, 'show']);
    Route::post('day/close', [DayController::class, 'close']);

    // Kasa
    Route::get('safe/status', [SafeController::class, 'getStatus']);
    Route::post('safe/opening', [SafeController::class, 'setOpening']);

    // Ek gelirler
    Route::get('incomes', [IncomeController::class, 'index']);
    Route::post('incomes', [IncomeController::class, 'store']);
    Route::delete('incomes/{id}', [IncomeController::class, 'destroy']);

    // Faturalar
    Route::get('bills', [BillController::class, 'index']);
    Route::post('bills', [BillController::class, 'store']);
    Route::put('bills/{id}/pay', [BillController::class, 'pay']);
    Route::put('bills/{id}/unpay', [BillController::class, 'unpay']);
    Route::delete('bills/{id}', [BillController::class, 'destroy']);

    // Son ödemesi gelen her şey (fatura, kira, vergi): bildirimler için
    Route::get('upcoming-payments', UpcomingPaymentController::class);

    // Malzeme carileri
    Route::get('materials', [MaterialController::class, 'index']);
    Route::post('materials', [MaterialController::class, 'store']);
    Route::get('materials/{id}/history', [MaterialController::class, 'history']);
    Route::post('materials/{id}/transactions', [MaterialController::class, 'addTransaction'])->middleware('feature:material_transactions');
    Route::delete('materials/{id}', [MaterialController::class, 'destroy']);
    Route::post('materials/{id}/unarchive', [MaterialController::class, 'unarchive']);

    // Kira, vergi, muhasebe
    Route::get('general-payments', [GeneralPaymentController::class, 'index']);
    Route::post('general-payments', [GeneralPaymentController::class, 'store']);
    Route::put('general-payments/{id}/pay', [GeneralPaymentController::class, 'pay']);
    Route::put('general-payments/{id}/unpay', [GeneralPaymentController::class, 'unpay']);
    Route::delete('general-payments/{id}', [GeneralPaymentController::class, 'destroy']);

    // Raporlar
    Route::middleware('feature:reports')->group(function () {
        Route::get('reports/monthly', [ReportController::class, 'monthly']);
        Route::get('reports/weekly', [ReportController::class, 'weekly']);
        Route::get('reports/monthly/link', [ReportController::class, 'link']);
    });
});
