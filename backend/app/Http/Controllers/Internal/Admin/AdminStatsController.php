<?php

namespace App\Http\Controllers\Internal\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\Customer;
use App\Models\Debt;
use App\Models\Expense;
use App\Models\GeneralPayment;
use App\Models\Income;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;

/**
 * Komuta paneli kartları (proje türü: hesap). İptal edilen kayıtlar sayılmaz.
 * Panel ana sayfası `customers` ve `debts_today` anahtarlarını özet satırında kullanır.
 * Grafik: son 7 günün satışı (veresiye + peşin, TL).
 */
class AdminStatsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $today = [now()->startOfDay(), now()->endOfDay()];
        $activeCustomers = Customer::whereNull('archived_at');

        $debtsToday = (float) Debt::whereBetween('date', $today)->sum('total_amount');
        $cashIn = (float) Payment::whereBetween('date', $today)->sum('amount')
            + (float) Income::whereBetween('date', $today)->sum('amount');
        $expenseToday = (float) Expense::whereBetween('date', $today)->sum('amount');

        // Son ödemesi 5 gün içinde olan ya da geçmiş, ödenmemiş fatura/kira/vergi
        $soon = now()->addDays(5)->toDateString();
        $duePayments = Bill::where('is_paid', false)->where('due_date', '<=', $soon)->count()
            + GeneralPayment::where('is_paid', false)->where('due_date', '<=', $soon)->count();

        $points = collect(range(6, 0))->map(function (int $daysAgo) {
            $range = [now()->subDays($daysAgo)->startOfDay(), now()->subDays($daysAgo)->endOfDay()];

            return [
                'date' => $range[0]->toDateString(),
                'value' => round((float) Debt::whereBetween('date', $range)->sum('total_amount')
                    + (float) Income::whereBetween('date', $range)->sum('amount'), 2),
            ];
        })->all();

        return response()->json([
            'success' => true,
            'data' => [
                'cards' => [
                    ['key' => 'debts_today', 'label' => 'Bugünkü adisyon', 'value' => Debt::whereBetween('date', $today)->count()],
                    ['key' => 'sales_today', 'label' => 'Bugün veresiye (TL)', 'value' => round($debtsToday, 2)],
                    ['key' => 'cash_in_today', 'label' => 'Bugün kasaya giren (TL)', 'value' => round($cashIn, 2)],
                    ['key' => 'expense_today', 'label' => 'Bugünkü gider (TL)', 'value' => round($expenseToday, 2)],
                    ['key' => 'receivable', 'label' => 'Müşterilerden alacak (TL)', 'value' => round((float) (clone $activeCustomers)->where('balance', '>', 0)->sum('balance'), 2)],
                    ['key' => 'customers', 'label' => 'Aktif müşteri', 'value' => (clone $activeCustomers)->count()],
                    ['key' => 'due_payments', 'label' => 'Ödemesi yaklaşan', 'value' => $duePayments],
                ],
                'series' => ['label' => 'Son 7 gün satış (TL)', 'points' => $points],
            ],
        ]);
    }
}
