<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    /**
     * Aktif ürünler. Her ürün son 30 günde kaç adet satıldığını
     * (`usage_count`, iptaller hariç) da taşır.
     * `?sort=popular` en çok satandan aza sıralar.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Product::query();

        if (! $request->boolean('include_inactive')) {
            $query->where('products.is_active', true);
        }

        if ($request->filled('search')) {
            $query->where('products.name', 'like', '%' . mb_substr((string) $request->input('search'), 0, 100) . '%');
        }

        $usage = DB::table('debt_items')
            ->join('debts', 'debts.id', '=', 'debt_items.debt_id')
            ->whereNull('debts.cancelled_at')
            ->where('debts.date', '>=', Carbon::now()->subDays(30)->startOfDay())
            ->groupBy('debt_items.product_id')
            ->select('debt_items.product_id', DB::raw('SUM(debt_items.quantity) as usage_count'));

        $query->leftJoinSub($usage, 'product_usage', 'product_usage.product_id', '=', 'products.id')
            ->select('products.*', DB::raw('COALESCE(product_usage.usage_count, 0) as usage_count'));

        if ($request->input('sort') === 'popular') {
            $query->orderByDesc('usage_count');
        }

        $products = $query->orderBy('products.name')->get()->each(function (Product $product) {
            $product->usage_count = (int) $product->usage_count;
        });

        return response()->json($products);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:products,name',
            'price' => 'required|numeric|min:0|max:1000000',
            'discount_price' => 'nullable|numeric|min:0|max:1000000',
        ]);

        $product = Product::create([
            'name' => $validated['name'],
            'price' => $validated['price'],
            'discount_price' => $validated['discount_price'] ?? null,
            'is_active' => true,
        ]);

        return response()->json($product, 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $product = Product::find($id);

        if (! $product) {
            return response()->json(['message' => 'Ürün bulunamadı.'], 404);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:products,name,' . $product->id,
            'price' => 'required|numeric|min:0|max:1000000',
            'discount_price' => 'sometimes|nullable|numeric|min:0|max:1000000',
            'is_active' => 'sometimes|boolean',
        ]);

        $product->update($validated);

        return response()->json($product);
    }

    /**
     * Ürünü pasife alır; eski adisyonlardaki bağlantılar korunur.
     */
    public function destroy($id): JsonResponse
    {
        $product = Product::find($id);

        if (! $product) {
            return response()->json(['message' => 'Ürün bulunamadı.'], 404);
        }

        $product->update(['is_active' => false]);

        return response()->json(['message' => 'Ürün kaldırıldı.']);
    }
}
