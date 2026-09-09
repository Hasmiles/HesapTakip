<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Debt;
use App\Models\DebtItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DebtController extends Controller
{
    /**
     * Store a newly created debt (Adisyon) in storage.
     */
    public function store(Request $request, $customerId): JsonResponse
    {
        $customer = Customer::find($customerId);

        if (!$customer) {
            return response()->json(['message' => 'Customer not found'], 404);
        }

        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'description' => 'nullable|string|max:255',
            'date' => 'nullable|date',
        ]);

        $date = isset($validated['date']) ? Carbon::parse($validated['date']) : Carbon::now();

        try {
            $debt = DB::transaction(function () use ($customer, $validated, $date) {
                // First calculate total amount and verify products
                $totalAmount = 0;
                $itemsData = [];

                foreach ($validated['items'] as $item) {
                    $product = Product::findOrFail($item['product_id']);
                    
                    $priceAtTime = (float) $product->price;

                    // Special customer pricing: 10 TL for Çay and Su
                    if ($customer->has_discount) {
                        $productNameLower = mb_strtolower(trim($product->name), 'UTF-8');
                        if ($productNameLower === 'çay' || $productNameLower === 'cay' || $productNameLower === 'su') {
                            $priceAtTime = 10.00;
                        }
                    }

                    $quantity = (int) $item['quantity'];
                    $totalPrice = $priceAtTime * $quantity;

                    $totalAmount += $totalPrice;

                    $itemsData[] = [
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                        'price_at_time' => $priceAtTime,
                        'total_price' => $totalPrice,
                    ];
                }

                // Create Debt record
                $debt = Debt::create([
                    'customer_id' => $customer->id,
                    'total_amount' => $totalAmount,
                    'description' => $validated['description'] ?? null,
                    'date' => $date,
                ]);

                // Create Debt Items
                foreach ($itemsData as $itemData) {
                    $itemData['debt_id'] = $debt->id;
                    DebtItem::create($itemData);
                }

                return $debt;
            });

            // Return loaded debt
            return response()->json($debt->load('items.product'), 201);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create debt transaction',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
