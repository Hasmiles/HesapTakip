<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Income;
use App\Models\Product;
use App\Services\DayBook;
use App\Services\SoldProducts;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Günün defteri: peşin satış, günün özeti, günü kapatma. */
class DayController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $date = $request->validate(['date' => 'nullable|date'])['date'] ?? null;

        return response()->json(DayBook::summary($date ? Carbon::parse($date) : Carbon::today()));
    }

    public function close(Request $request): JsonResponse
    {
        $validated = $request->validate(['counted_amount' => 'required|numeric|min:0|max:100000000']);

        return response()->json(DB::transaction(fn () => DayBook::close((float) $validated['counted_amount'])));
    }

    /** Peşin satış: gelir olarak yazılır, para kasaya girer. Geri almak için DELETE incomes/{id}. */
    public function sale(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1|max:100',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:1000',
        ]);

        $income = DB::transaction(function () use ($validated) {
            $income = Income::create(['amount' => 0, 'description' => 'Peşin satış', 'date' => Carbon::now()]);

            foreach ($validated['items'] as $item) {
                $product = Product::findOrFail($item['product_id']);
                $income->items()->create([
                    'product_id' => $product->id,
                    'quantity' => (int) $item['quantity'],
                    'price_at_time' => $product->price,
                    'total_price' => round((float) $product->price * (int) $item['quantity'], 2),
                ]);
            }

            $income->load('items.product');
            $income->update([
                'amount' => round((float) $income->items->sum('total_price'), 2),
                'description' => SoldProducts::describe($income->items),
            ]);

            return $income;
        });

        return response()->json($income, 201);
    }
}
