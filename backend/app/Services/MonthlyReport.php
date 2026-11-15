<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Customer;
use App\Models\Debt;
use App\Models\Expense;
use App\Models\GeneralPayment;
use App\Models\Income;
use App\Models\MaterialTransaction;
use App\Models\Payment;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

/**
 * Aylık işletme raporu: gelir, gider, veresiye, en çok satanlar, en çok
 * borcu olanlar. İptal edilen adisyon ve tahsilatlar hesaba katılmaz.
 */
class MonthlyReport
{
    private const MONTHS = [
        1 => 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran',
        'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık',
    ];

    private const METHODS = [
        'cash' => 'Nakit',
        'credit_card' => 'Kredi Kartı',
        'bank_transfer' => 'Havale/EFT',
    ];

    public static function parseMonth(?string $month): Carbon
    {
        if ($month && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfMonth();
        }

        return Carbon::now()->startOfMonth();
    }

    public static function label(Carbon $month): string
    {
        return self::MONTHS[$month->month] . ' ' . $month->year;
    }

    public function build(Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $range = [$start, $end];

        $paymentsByMethod = Payment::whereBetween('date', $range)
            ->select('payment_method', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as count'))
            ->groupBy('payment_method')
            ->get()
            ->map(fn ($row) => [
                'method' => $row->payment_method,
                'label' => self::METHODS[$row->payment_method] ?? $row->payment_method,
                'total' => round((float) $row->total, 2),
                'count' => (int) $row->count,
            ])
            ->values();

        $customerPayments = round($paymentsByMethod->sum('total'), 2);
        $extraIncomes = round((float) Income::whereBetween('date', $range)->sum('amount'), 2);
        $expenses = round((float) Expense::whereBetween('date', $range)->sum('amount'), 2);
        $debtsIssued = round((float) Debt::whereBetween('date', $range)->sum('total_amount'), 2);

        $billsPaid = round((float) Bill::where('is_paid', true)
            ->whereBetween('paid_at', [$start->toDateString(), $end->toDateString()])
            ->sum('amount'), 2);
        $generalPayments = round((float) GeneralPayment::whereBetween('paid_at', [$start->toDateString(), $end->toDateString()])
            ->sum('amount'), 2);

        $materialPurchases = round((float) MaterialTransaction::where('type', 'purchase')
            ->whereBetween('date', $range)->sum('amount'), 2);
        $materialPayments = round((float) MaterialTransaction::where('type', 'payment')
            ->whereBetween('date', $range)->sum('amount'), 2);

        $topProducts = DB::table('debt_items')
            ->join('debts', 'debts.id', '=', 'debt_items.debt_id')
            ->leftJoin('products', 'products.id', '=', 'debt_items.product_id')
            ->whereNull('debts.cancelled_at')
            ->whereBetween('debts.date', $range)
            ->groupBy('debt_items.product_id', 'products.name')
            ->select(
                'products.name',
                DB::raw('SUM(debt_items.quantity) as quantity'),
                DB::raw('SUM(debt_items.total_price) as revenue')
            )
            ->orderByDesc('quantity')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name ?? 'Silinmiş Ürün',
                'quantity' => (int) $row->quantity,
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->values();

        $topDebtors = Customer::where('balance', '>', 0)
            ->orderByDesc('balance')
            ->limit(10)
            ->get(['id', 'name', 'phone', 'balance'])
            ->map(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'phone' => $c->phone,
                'balance' => round((float) $c->balance, 2),
            ])
            ->values();

        $totalIncome = round($customerPayments + $extraIncomes, 2);

        return [
            'month' => $start->format('Y-m'),
            'label' => self::label($start),
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'income' => [
                'customer_payments' => $customerPayments,
                'extra_incomes' => $extraIncomes,
                'total' => $totalIncome,
                'by_method' => $paymentsByMethod,
            ],
            'expenses' => $expenses,
            'net_cash' => round($totalIncome - $expenses, 2),
            'debts_issued' => $debtsIssued,
            'bills_paid' => $billsPaid,
            'general_payments' => $generalPayments,
            'material_purchases' => $materialPurchases,
            'material_payments' => $materialPayments,
            'total_receivable' => round((float) Customer::where('balance', '>', 0)->sum('balance'), 2),
            'top_products' => $topProducts,
            'top_debtors' => $topDebtors,
            'daily' => $this->daily($start, $end),
        ];
    }

    /**
     * Gün gün tahsilat, ek gelir, gider ve yazılan veresiye.
     */
    private function daily(Carbon $start, Carbon $end): array
    {
        $sumByDay = function ($query, string $column) {
            return $query->select(DB::raw('DATE(date) as day'), DB::raw("SUM($column) as total"))
                ->groupBy(DB::raw('DATE(date)'))
                ->pluck('total', 'day');
        };

        $range = [$start, $end];
        $payments = $sumByDay(Payment::whereBetween('date', $range), 'amount');
        $incomes = $sumByDay(Income::whereBetween('date', $range), 'amount');
        $expenses = $sumByDay(Expense::whereBetween('date', $range), 'amount');
        $debts = $sumByDay(Debt::whereBetween('date', $range), 'total_amount');

        $days = [];
        foreach (CarbonPeriod::create($start, $end->copy()->startOfDay()) as $day) {
            $key = $day->toDateString();
            $days[] = [
                'date' => $key,
                'customer_payments' => round((float) ($payments[$key] ?? 0), 2),
                'extra_incomes' => round((float) ($incomes[$key] ?? 0), 2),
                'expenses' => round((float) ($expenses[$key] ?? 0), 2),
                'debts_issued' => round((float) ($debts[$key] ?? 0), 2),
            ];
        }

        return $days;
    }
}
