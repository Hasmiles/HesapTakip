<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\DebtController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\SafeController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\IncomeController;
use App\Http\Controllers\Api\BillController;
use App\Http\Controllers\Api\MaterialController;
use App\Http\Controllers\Api\GeneralPaymentController;

// Dashboard Period Stats API
Route::get('dashboard/stats', [DashboardController::class, 'getStats']);

// Customers API
Route::get('customers', [CustomerController::class, 'index']);
Route::post('customers', [CustomerController::class, 'store']);
Route::get('customers/{id}', [CustomerController::class, 'show']);
Route::put('customers/{id}', [CustomerController::class, 'update']);
Route::get('customers/{id}/history', [CustomerController::class, 'history']);

// Debts (Adisyon) API
Route::post('customers/{id}/debts', [DebtController::class, 'store']);

// Payments (Tahsilat) API
Route::post('customers/{id}/payments', [PaymentController::class, 'store']);

// Products API
Route::get('products', [ProductController::class, 'index']);
Route::post('products', [ProductController::class, 'store']);
Route::put('products/{id}', [ProductController::class, 'update']);
Route::delete('products/{id}', [ProductController::class, 'destroy']);

// Expenses API
Route::get('expenses', [ExpenseController::class, 'index']);
Route::post('expenses', [ExpenseController::class, 'store']);
Route::delete('expenses/{id}', [ExpenseController::class, 'destroy']);

// Safe (Kasa) API
Route::get('safe/status', [SafeController::class, 'getStatus']);
Route::post('safe/opening', [SafeController::class, 'setOpening']);

// Incomes (Ek Gelirler / Kazançlar) API
Route::get('incomes', [IncomeController::class, 'index']);
Route::post('incomes', [IncomeController::class, 'store']);
Route::delete('incomes/{id}', [IncomeController::class, 'destroy']);

// Bills (Faturalar) API
Route::get('bills', [BillController::class, 'index']);
Route::post('bills', [BillController::class, 'store']);
Route::put('bills/{id}/pay', [BillController::class, 'pay']);
Route::delete('bills/{id}', [BillController::class, 'destroy']);

// Material Accounts & Transactions (Malzeme Cari Takibi) API
Route::get('materials', [MaterialController::class, 'index']);
Route::post('materials', [MaterialController::class, 'store']);
Route::get('materials/{id}/history', [MaterialController::class, 'history']);
Route::post('materials/{id}/transactions', [MaterialController::class, 'addTransaction']);
Route::delete('materials/{id}', [MaterialController::class, 'destroy']);

// General Payments (Kira, Vergi, Muhasebe) API
Route::get('general-payments', [GeneralPaymentController::class, 'index']);
Route::post('general-payments', [GeneralPaymentController::class, 'store']);
Route::delete('general-payments/{id}', [GeneralPaymentController::class, 'destroy']);
