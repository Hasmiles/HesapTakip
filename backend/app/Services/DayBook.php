<?php

namespace App\Services;

use App\Models\DailySafe;
use App\Models\Debt;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Günün defteri: gün içinde yazılanlar, kasada olması gereken para, günü kapatma.
 *
 * Genel borç ve bugün yazılan: müşterinin bakiyesi (customers.balance) veresiye
 * yazıldığı an artar; hiçbir kayıt günü kapatmaya bağlı kalıp kaybolmaz. Ekranda
 * "genel borç" ile "bugün yazılan" ayrı gösterilir; gün kapanınca (ya da
 * kapatmak unutulursa gece yarısı) bugünkü tutar genel borca geçmiş olur.
 */
class DayBook
{
    public static function forDate(Carbon $day): ?DailySafe
    {
        return DailySafe::whereDate('date', $day->toDateString())->first();
    }

    /**
     * Günün açılış parası. Elle yazılmadıysa son bilinen kasadan devreder:
     * kapatılmış günde sayılan para, kapatılmamışsa o günün açılışı + hareketler.
     *
     * @return array{0: float, 1: bool} tutar, elle yazılmış mı
     */
    public static function opening(Carbon $day): array
    {
        if ($safe = self::forDate($day)) {
            return [(float) $safe->opening_balance, true];
        }

        $start = $day->copy()->startOfDay();
        $last = DailySafe::whereDate('date', '<', $day->toDateString())->orderByDesc('date')->first();

        if (! $last) {
            return [self::cashFlow(null, $start), false];
        }
        if ($last->closed_at) {
            return [round((float) $last->counted_amount + self::cashFlow($last->closed_at, $start, true), 2), false];
        }

        return [round((float) $last->opening_balance + self::cashFlow($last->date->copy()->startOfDay(), $start), 2), false];
    }

    /** Nakit hareket: nakit tahsilat + peşin satış/ek gelir − gider. Kart ve havale kasaya girmez. */
    private static function cashFlow(?Carbon $from, Carbon $before, bool $exclusive = false): float
    {
        $sum = fn ($query) => (float) $query
            ->when($from, fn ($q) => $q->where('date', $exclusive ? '>' : '>=', $from))
            ->where('date', '<', $before)
            ->sum('amount');

        return round($sum(Payment::where('payment_method', 'cash')) + $sum(Income::query()) - $sum(Expense::query()), 2);
    }

    public static function summary(Carbon $day): array
    {
        $range = [$day->copy()->startOfDay(), $day->copy()->endOfDay()];
        [$opening, $explicit] = self::opening($day);

        $debts = Debt::with(['customer', 'items.product'])->whereBetween('date', $range)->get();
        $payments = Payment::with('customer')->whereBetween('date', $range)->get();
        $incomes = Income::withCount('items')->whereBetween('date', $range)->get();
        $expenses = Expense::whereBetween('date', $range)->get();

        $entry = fn (string $kind, $row, string $title, ?string $detail, $amount, array $extra = []) => [
            'kind' => $kind,
            'id' => $row->id,
            'title' => $title,
            'detail' => $detail,
            'amount' => round((float) $amount, 2),
            'date' => $row->date->toIso8601String(),
        ] + $extra;

        $entries = collect()
            ->concat($debts->map(fn (Debt $d) => $entry(
                'debt', $d, $d->customer?->name ?? 'Silinmiş kişi',
                SoldProducts::describe($d->items) ?: $d->description,
                $d->total_amount, ['customer_id' => $d->customer_id]
            )))
            ->concat($payments->map(fn (Payment $p) => $entry(
                'payment', $p, $p->customer?->name ?? 'Silinmiş kişi', $p->description,
                $p->amount, ['customer_id' => $p->customer_id, 'payment_method' => $p->payment_method]
            )))
            ->concat($incomes->map(fn (Income $i) => $entry($i->items_count ? 'sale' : 'income', $i, $i->description, null, $i->amount)))
            ->concat($expenses->map(fn (Expense $e) => $entry('expense', $e, $e->description, null, $e->amount)))
            ->sortByDesc('date')
            ->values();

        $cashPayments = (float) $payments->where('payment_method', 'cash')->sum('amount');
        $income = (float) $incomes->sum('amount');
        $outcome = (float) $expenses->sum('amount');
        $safe = self::forDate($day);

        return [
            'date' => $day->toDateString(),
            'opening' => round($opening, 2),
            'opening_explicit' => $explicit,
            'cash_sales' => round($income, 2),
            'credit_sales' => round((float) $debts->sum('total_amount'), 2),
            'payments' => round((float) $payments->sum('amount'), 2),
            'payments_cash' => round($cashPayments, 2),
            'expenses' => round($outcome, 2),
            'expected_cash' => round($opening + $cashPayments + $income - $outcome, 2),
            'pending_credit' => $day->isToday() ? round((float) self::pendingDebts()->sum(), 2) : 0,
            'closed_at' => $safe?->closed_at?->toIso8601String(),
            'counted' => $safe?->closed_at ? (float) $safe->counted_amount : null,
            'entries' => $entries,
        ];
    }

    /** Bugünü kapatır. Yeniden kapatılırsa sayım güncellenir. */
    public static function close(float $counted): array
    {
        $today = Carbon::today();
        $summary = self::summary($today);
        $pending = self::pendingDebts();

        $safe = self::forDate($today) ?? new DailySafe(['date' => $today->toDateString()]);
        $safe->fill([
            'opening_balance' => $summary['opening'],
            'expected_amount' => $summary['expected_cash'],
            'counted_amount' => round($counted, 2),
            'closed_at' => Carbon::now(),
        ])->save();

        return [
            'sales' => round($summary['cash_sales'] + $summary['credit_sales'], 2),
            'expenses' => $summary['expenses'],
            'expected_cash' => $summary['expected_cash'],
            'counted' => round($counted, 2),
            'difference' => round($counted - $summary['expected_cash'], 2),
            'credit_added' => round((float) $pending->sum(), 2),
            'credit_people' => $pending->count(),
        ];
    }

    /**
     * Henüz genel borca geçmemiş (bugün, son kapatmadan sonra yazılan) veresiye.
     *
     * @return Collection<int, float> müşteri id => tutar
     */
    public static function pendingDebts(): Collection
    {
        $closedAt = self::forDate(Carbon::today())?->closed_at;

        return Debt::query()
            ->when(
                $closedAt,
                fn ($q) => $q->where('date', '>', $closedAt),
                fn ($q) => $q->where('date', '>=', Carbon::today())
            )
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(total_amount) as total')
            ->pluck('total', 'customer_id')
            ->map(fn ($v) => (float) $v);
    }

    /** Bakiyeyi genel borç ve bugün yazılan olarak ayırır. Bugünkü ödeme önce genel borçtan düşer. */
    public static function split(float $balance, float $pending): array
    {
        $today = min($pending, max($balance, 0));

        return ['today_debt' => round($today, 2), 'general_debt' => round($balance - $today, 2)];
    }
}
