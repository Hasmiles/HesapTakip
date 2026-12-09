<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Debt;
use App\Models\DebtItem;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DebtController extends Controller
{
    /**
     * Müşteriye adisyon yazar. Her satır o anki fiyatla saklanır.
     */
    public function store(Request $request, $customerId): JsonResponse
    {
        $customer = Customer::find($customerId);

        if (! $customer) {
            return response()->json(['message' => 'Müşteri bulunamadı.'], 404);
        }

        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:1000',
            'description' => 'nullable|string|max:255',
            'date' => 'nullable|date',
        ]);

        $date = isset($validated['date']) ? Carbon::parse($validated['date']) : Carbon::now();

        $debt = DB::transaction(function () use ($customer, $validated, $date) {
            $totalAmount = 0.0;
            $itemsData = [];

            foreach ($validated['items'] as $item) {
                $product = Product::findOrFail($item['product_id']);
                $priceAtTime = $this->priceFor($product, $customer);
                $quantity = (int) $item['quantity'];
                $totalPrice = round($priceAtTime * $quantity, 2);

                $totalAmount += $totalPrice;
                $itemsData[] = [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'price_at_time' => $priceAtTime,
                    'total_price' => $totalPrice,
                ];
            }

            $debt = Debt::create([
                'customer_id' => $customer->id,
                'total_amount' => round($totalAmount, 2),
                'description' => $validated['description'] ?? null,
                'date' => $date,
            ]);

            foreach ($itemsData as $itemData) {
                $debt->items()->create($itemData);
            }

            return $debt;
        });

        return response()->json($debt->load('items.product'), 201);
    }

    /**
     * Adisyonu iptal eder. Kayıt silinmez; bakiye observer üzerinden geri alınır.
     */
    public function cancel(Request $request, $customerId, $debtId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);

        // Satır kilitlenir: aynı kayıt aynı anda iki kez iptal edilirse
        // bakiye iki kez geri alınmasın.
        $error = DB::transaction(function () use ($customerId, $debtId, $validated) {
            $debt = Debt::withCancelled()
                ->where('customer_id', $customerId)
                ->lockForUpdate()
                ->find($debtId);

            if (! $debt) {
                return response()->json(['message' => 'Adisyon bulunamadı.'], 404);
            }

            if ($debt->isCancelled()) {
                return response()->json(['message' => 'Bu adisyon zaten iptal edilmiş.'], 422);
            }

            $debt->update([
                'cancelled_at' => Carbon::now(),
                'cancel_reason' => $validated['reason'] ?? null,
            ]);

            return null;
        });

        if ($error) {
            return $error;
        }

        return response()->json([
            'message' => 'Adisyon iptal edildi.',
            'customer' => Customer::find($customerId),
        ]);
    }

    /**
     * İndirimli müşteriye, ürünün indirimli fiyatı tanımlıysa o fiyat uygulanır.
     */
    private function priceFor(Product $product, Customer $customer): float
    {
        if ($customer->has_discount && $product->discount_price !== null) {
            return (float) $product->discount_price;
        }

        return (float) $product->price;
    }
}
