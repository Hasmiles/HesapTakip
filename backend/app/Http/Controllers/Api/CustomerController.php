<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class CustomerController extends Controller
{
    /**
     * Display a listing of the customers.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Customer::query();

        if ($request->has('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        // Return alphabetically sorted customers
        $customers = $query->orderBy('name')->get();

        return response()->json($customers);
    }

    /**
     * Store a newly created customer in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'has_discount' => 'nullable|boolean',
        ]);

        $customer = Customer::create([
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'has_discount' => $validated['has_discount'] ?? false,
            'balance' => 0.00, // Initial balance is 0
        ]);

        return response()->json($customer, 201);
    }

    /**
     * Display the specified customer.
     */
    public function show($id): JsonResponse
    {
        $customer = Customer::find($id);

        if (!$customer) {
            return response()->json(['message' => 'Customer not found'], 404);
        }

        return response()->json($customer);
    }

    /**
     * Update the specified customer in storage.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $customer = Customer::find($id);

        if (!$customer) {
            return response()->json(['message' => 'Customer not found'], 404);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'has_discount' => 'nullable|boolean',
        ]);

        $customer->update($validated);

        return response()->json($customer);
    }

    /**
     * Display customer transaction history (debts and payments chronological log).
     */
    public function history($id): JsonResponse
    {
        $customer = Customer::find($id);

        if (!$customer) {
            return response()->json(['message' => 'Customer not found'], 404);
        }

        // Get debts with items and their products
        $debts = $customer->debts()->with('items.product')->get()->map(function ($debt) {
            return [
                'id' => $debt->id,
                'type' => 'debt',
                'amount' => (float) $debt->total_amount,
                'description' => $debt->description,
                'date' => $debt->date->toIso8601String(),
                'items' => $debt->items->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'product_name' => $item->product ? $item->product->name : 'Silinmiş Ürün',
                        'quantity' => $item->quantity,
                        'price_at_time' => (float) $item->price_at_time,
                        'total_price' => (float) $item->total_price,
                    ];
                })
            ];
        });

        // Get payments
        $payments = $customer->payments()->get()->map(function ($payment) {
            return [
                'id' => $payment->id,
                'type' => 'payment',
                'amount' => (float) $payment->amount,
                'payment_method' => $payment->payment_method,
                'description' => $payment->description,
                'date' => $payment->date->toIso8601String(),
                'items' => []
            ];
        });

        // Merge and sort by date descending
        $history = $debts->concat($payments)->sortByDesc('date')->values()->all();

        return response()->json($history);
    }
}
