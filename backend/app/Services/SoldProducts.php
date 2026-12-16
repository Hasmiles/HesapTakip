<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satılan ürünler: veresiye (debt_items) ve peşin satış (income_items) birlikte.
 * İptal edilen veresiyeler sayılmaz.
 */
class SoldProducts
{
    /** Satır satır: product_id, quantity, total_price */
    public static function rows(Carbon $start, ?Carbon $end = null): Builder
    {
        $columns = fn (string $t) => ["$t.product_id", "$t.quantity", "$t.total_price"];

        $cash = DB::table('income_items')
            ->join('incomes', 'incomes.id', '=', 'income_items.income_id')
            ->where('incomes.date', '>=', $start)
            ->when($end, fn ($q) => $q->where('incomes.date', '<=', $end))
            ->select($columns('income_items'));

        return DB::table('debt_items')
            ->join('debts', 'debts.id', '=', 'debt_items.debt_id')
            ->whereNull('debts.cancelled_at')
            ->where('debts.date', '>=', $start)
            ->when($end, fn ($q) => $q->where('debts.date', '<=', $end))
            ->select($columns('debt_items'))
            ->unionAll($cash);
    }

    /** Çok satandan aza: name, quantity, total */
    public static function totals(Carbon $start, Carbon $end, ?int $limit = null): Collection
    {
        return DB::query()
            ->fromSub(self::rows($start, $end), 'sold')
            ->leftJoin('products', 'products.id', '=', 'sold.product_id')
            ->groupBy('sold.product_id', 'products.name')
            ->select('products.name', DB::raw('SUM(sold.quantity) as quantity'), DB::raw('SUM(sold.total_price) as total'))
            ->orderByDesc('quantity')
            ->when($limit, fn ($q) => $q->limit($limit))
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name ?? 'Silinmiş Ürün',
                'quantity' => (int) $row->quantity,
                'total' => round((float) $row->total, 2),
            ])
            ->values();
    }

    /** "4 çay, 1 kaşarlı tost" */
    public static function describe(iterable $items): string
    {
        $parts = collect($items)->map(function ($item) {
            $name = $item->product?->name ?? 'silinmiş ürün';
            // Türkçe küçük harf; "Türk kahvesi" özel ad olduğu için kalır.
            $lower = str_starts_with($name, 'Türk')
                ? $name
                : mb_strtolower(strtr($name, ['I' => 'ı', 'İ' => 'i']), 'UTF-8');

            return $item->quantity . ' ' . $lower;
        });

        return mb_strimwidth($parts->implode(', '), 0, 250, '…', 'UTF-8');
    }
}
