<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailySafe;
use App\Models\Debt;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SafeController extends Controller
{
    /**
     * Get the safe (kasa) status report for a given date.
     */
    public function getStatus(Request $request): JsonResponse
    {
        $dateParam = $request->validate(['date' => 'nullable|date'])['date'] ?? null;
        $targetDate = $dateParam ? Carbon::parse($dateParam) : Carbon::today();
        $dateString = $targetDate->toDateString();

        $startOfTargetDay = $targetDate->copy()->startOfDay();
        $endOfTargetDay = $targetDate->copy()->endOfDay();

        // 1. Check if an explicit Opening Cash (Güne Başlama Parası) was set for this date
        $dailySafe = DailySafe::where('date', $dateString)->first();

        if ($dailySafe) {
            $openingBalance = (float) $dailySafe->opening_balance;
            $hasExplicitOpening = true;
        } else {
            // Fallback: Calculate carry-over balance from all previous days
            $prevPayments = Payment::where('date', '<', $startOfTargetDay)->sum('amount');
            $prevIncomes = Income::where('date', '<', $startOfTargetDay)->sum('amount');
            $prevExpenses = Expense::where('date', '<', $startOfTargetDay)->sum('amount');
            $openingBalance = (float) (($prevPayments + $prevIncomes) - $prevExpenses);
            $hasExplicitOpening = false;
        }

        // 2. Daily Customer Collections (Payments)
        $dailyPaymentsQuery = Payment::with('customer')
            ->whereBetween('date', [$startOfTargetDay, $endOfTargetDay]);
        $dailyPaymentsAmount = (float) $dailyPaymentsQuery->sum('amount');
        $paymentsList = $dailyPaymentsQuery->orderBy('date', 'desc')->get()->map(function ($payment) {
            return [
                'id' => $payment->id,
                'type' => 'payment',
                'amount' => (float) $payment->amount,
                'customer_name' => $payment->customer ? $payment->customer->name : 'Bilinmeyen Müşteri',
                'customer_id' => $payment->customer_id,
                'payment_method' => $payment->payment_method,
                'description' => $payment->description,
                'date' => $payment->date->toIso8601String()
            ];
        });

        // 3. Daily Extra Revenues (Incomes)
        $dailyIncomesQuery = Income::whereBetween('date', [$startOfTargetDay, $endOfTargetDay]);
        $dailyIncomesAmount = (float) $dailyIncomesQuery->sum('amount');
        $incomesList = $dailyIncomesQuery->orderBy('date', 'desc')->get()->map(function ($income) {
            return [
                'id' => $income->id,
                'type' => 'income',
                'amount' => (float) $income->amount,
                'description' => $income->description,
                'date' => $income->date->toIso8601String()
            ];
        });

        // Total Day Income (Collections + Extra Revenues)
        $totalDailyIncome = $dailyPaymentsAmount + $dailyIncomesAmount;

        // 4. Daily Expenses
        $dailyExpensesQuery = Expense::whereBetween('date', [$startOfTargetDay, $endOfTargetDay]);
        $dailyOutcome = (float) $dailyExpensesQuery->sum('amount');
        $expensesList = $dailyExpensesQuery->orderBy('date', 'desc')->get()->map(function ($expense) {
            return [
                'id' => $expense->id,
                'type' => 'expense',
                'amount' => (float) $expense->amount,
                'description' => $expense->description,
                'date' => $expense->date->toIso8601String()
            ];
        });

        // 5. Net day change & closing balance
        $netChange = $totalDailyIncome - $dailyOutcome;
        $closingBalance = $openingBalance + $netChange;

        // 6. Gün sonu için: veresiyeye yazılan (satıldı ama para kasaya girmedi) ve satılan ürünler
        $dayRange = [$startOfTargetDay, $endOfTargetDay];
        $debtsIssued = (float) Debt::whereBetween('date', $dayRange)->sum('total_amount');
        $debtCount = Debt::whereBetween('date', $dayRange)->count();
        $soldProducts = DB::table('debt_items')
            ->join('debts', 'debts.id', '=', 'debt_items.debt_id')
            ->leftJoin('products', 'products.id', '=', 'debt_items.product_id')
            ->whereNull('debts.cancelled_at')
            ->whereBetween('debts.date', $dayRange)
            ->groupBy('debt_items.product_id', 'products.name')
            ->select('products.name', DB::raw('SUM(debt_items.quantity) as quantity'), DB::raw('SUM(debt_items.total_price) as total'))
            ->orderByDesc('quantity')
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name ?? 'Silinmiş ürün',
                'quantity' => (int) $row->quantity,
                'total' => round((float) $row->total, 2),
            ])
            ->values();
        $paymentsByMethod = Payment::whereBetween('date', $dayRange)
            ->select('payment_method', DB::raw('SUM(amount) as total'))
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method')
            ->map(fn ($v) => round((float) $v, 2));

        // 7. Cumulative totals
        $allTimeCollections = Payment::sum('amount');
        $allTimeIncomes = Income::sum('amount');
        $allTimeExpenses = Expense::sum('amount');
        $cumulativeBalance = (float) (($allTimeCollections + $allTimeIncomes) - $allTimeExpenses);

        return response()->json([
            'date' => $dateString,
            'opening_balance' => $openingBalance,
            'has_explicit_opening' => $hasExplicitOpening,
            'opening_notes' => $dailySafe ? $dailySafe->notes : null,
            'customer_payments' => $dailyPaymentsAmount,
            'extra_incomes' => $dailyIncomesAmount,
            'daily_income' => $totalDailyIncome,
            'daily_outcome' => $dailyOutcome,
            'net_change' => $netChange,
            'closing_balance' => $closingBalance,
            'cumulative_balance' => $cumulativeBalance,
            'debts_issued' => $debtsIssued,
            'debt_count' => $debtCount,
            'sold_products' => $soldProducts,
            'payments_by_method' => $paymentsByMethod,
            'payments' => $paymentsList,
            'incomes' => $incomesList,
            'expenses' => $expensesList,
        ]);
    }

    /**
     * Set or update opening cash balance (Güne Başlama Parası) for a date.
     */
    public function setOpening(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => 'nullable|date',
            'opening_balance' => 'required|numeric|min:0|max:100000000',
            'notes' => 'nullable|string|max:255',
        ]);

        $targetDate = isset($validated['date']) ? Carbon::parse($validated['date'])->toDateString() : Carbon::today()->toDateString();

        $dailySafe = DailySafe::updateOrCreate(
            ['date' => $targetDate],
            [
                'opening_balance' => $validated['opening_balance'],
                'notes' => $validated['notes'] ?? null,
            ]
        );

        return response()->json([
            'message' => 'Güne başlama kasası başarıyla kaydedildi.',
            'daily_safe' => $dailySafe
        ]);
    }
}
