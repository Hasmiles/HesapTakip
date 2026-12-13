<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Debt;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Payment;
use App\Models\Bill;
use App\Models\GeneralPayment;
use App\Models\MaterialAccount;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;

class DashboardController extends Controller
{
    /**
     * Get statistics for a specific period (today, week, month, year).
     */
    public function getStats(Request $request): JsonResponse
    {
        $period = $request->input('period', 'today');
        $now = Carbon::now();

        switch ($period) {
            case 'week':
                $startDate = $now->copy()->subDays(6)->startOfDay();
                $label = 'Son 7 Gün';
                break;
            case 'month':
                $startDate = $now->copy()->subDays(29)->startOfDay();
                $label = 'Son 30 Gün';
                break;
            case 'year':
                $startDate = $now->copy()->subDays(364)->startOfDay();
                $label = 'Son 1 Yıl';
                break;
            case 'today':
            default:
                $period = 'today';
                $startDate = $now->copy()->startOfDay();
                $label = 'Bugün';
                break;
        }

        $endDate = $now->copy()->endOfDay();

        // 1. Incomes & Payments in period
        $customerPayments = (float) Payment::whereBetween('date', [$startDate, $endDate])->sum('amount');
        $extraIncomes = (float) Income::whereBetween('date', [$startDate, $endDate])->sum('amount');
        $totalIncome = $customerPayments + $extraIncomes;

        // 2. Expenses in period
        $totalExpense = (float) Expense::whereBetween('date', [$startDate, $endDate])->sum('amount');

        // 3. Net Cash flow in period
        $netCash = $totalIncome - $totalExpense;

        // 4. Debts created (Veresiye yazılan) in period
        $debtsIssued = (float) Debt::whereBetween('date', [$startDate, $endDate])->sum('total_amount');

        // 5. Total outstanding customer balance (All-time receivable)
        $totalCustomerDebt = (float) Customer::where('balance', '>', 0)->sum('balance');

        // 6. Pending bills & material liabilities
        $pendingBills = (float) Bill::where('is_paid', false)->sum('amount');
        $pendingGeneral = (float) GeneralPayment::where('is_paid', false)->sum('amount');
        $materialDebt = (float) MaterialAccount::sum('balance');
        $totalBusinessLiabilities = $pendingBills + $pendingGeneral + $materialDebt;

        return response()->json([
            'period' => $period,
            'period_label' => $label,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'customer_payments' => $customerPayments,
            'extra_incomes' => $extraIncomes,
            'total_income' => $totalIncome,
            'total_expense' => $totalExpense,
            'net_cash' => $netCash,
            'debts_issued' => $debtsIssued,
            'total_customer_debt' => $totalCustomerDebt,
            'pending_bills' => $pendingBills,
            'pending_general' => $pendingGeneral,
            'material_debt' => $materialDebt,
            'total_business_liabilities' => $totalBusinessLiabilities,
        ]);
    }
}
