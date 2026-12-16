<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Debt;
use App\Models\Payment;
use App\Services\DayBook;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    /**
     * Müşteri listesi. Arşivdekiler varsayılan olarak gizlenir;
     * `?archived=1` sadece arşivdekileri getirir.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Customer::query();

        if ($request->boolean('archived')) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $pending = DayBook::pendingDebts();

        return response()->json($query->orderBy('name')->get()->map(
            fn (Customer $c) => $c->toArray() + DayBook::split((float) $c->balance, $pending[$c->id] ?? 0.0)
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());

        $customer = Customer::create([
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'has_discount' => $validated['has_discount'] ?? false,
            'balance' => 0.00,
        ]);

        return response()->json($customer, 201);
    }

    public function show($id): JsonResponse
    {
        $customer = Customer::find($id);

        if (! $customer) {
            return response()->json(['message' => 'Müşteri bulunamadı.'], 404);
        }

        $pending = DayBook::pendingDebts()[$customer->id] ?? 0.0;

        return response()->json($customer->toArray() + DayBook::split((float) $customer->balance, $pending));
    }

    public function update(Request $request, $id): JsonResponse
    {
        $customer = Customer::find($id);

        if (! $customer) {
            return response()->json(['message' => 'Müşteri bulunamadı.'], 404);
        }

        $customer->update($request->validate($this->rules()));

        return response()->json($customer);
    }

    /**
     * Müşteriyi arşive kaldırır. Kayıtları ve bakiyesi korunur, sadece listede görünmez.
     */
    public function archive($id): JsonResponse
    {
        $customer = Customer::find($id);

        if (! $customer) {
            return response()->json(['message' => 'Müşteri bulunamadı.'], 404);
        }

        $customer->update(['archived_at' => Carbon::now()]);

        return response()->json([
            'message' => 'Müşteri arşive kaldırıldı.',
            'customer' => $customer,
        ]);
    }

    public function unarchive($id): JsonResponse
    {
        $customer = Customer::find($id);

        if (! $customer) {
            return response()->json(['message' => 'Müşteri bulunamadı.'], 404);
        }

        $customer->update(['archived_at' => null]);

        return response()->json([
            'message' => 'Müşteri arşivden çıkarıldı.',
            'customer' => $customer,
        ]);
    }

    /**
     * Adisyon ve tahsilat geçmişi, yeniden eskiye. İptal edilenler de
     * `cancelled` işaretiyle listelenir.
     */
    public function history($id): JsonResponse
    {
        $customer = Customer::find($id);

        if (! $customer) {
            return response()->json(['message' => 'Müşteri bulunamadı.'], 404);
        }

        $debts = Debt::withCancelled()
            ->where('customer_id', $customer->id)
            ->with('items.product')
            ->get()
            ->map(fn (Debt $debt) => [
                'id' => $debt->id,
                'type' => 'debt',
                'amount' => (float) $debt->total_amount,
                'description' => $debt->description,
                'date' => $debt->date->toIso8601String(),
                'cancelled' => $debt->isCancelled(),
                'cancelled_at' => $debt->cancelled_at?->toIso8601String(),
                'cancel_reason' => $debt->cancel_reason,
                'items' => $debt->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_name' => $item->product ? $item->product->name : 'Silinmiş Ürün',
                    'quantity' => $item->quantity,
                    'price_at_time' => (float) $item->price_at_time,
                    'total_price' => (float) $item->total_price,
                ]),
            ]);

        $payments = Payment::withCancelled()
            ->where('customer_id', $customer->id)
            ->get()
            ->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'type' => 'payment',
                'amount' => (float) $payment->amount,
                'payment_method' => $payment->payment_method,
                'description' => $payment->description,
                'date' => $payment->date->toIso8601String(),
                'cancelled' => $payment->isCancelled(),
                'cancelled_at' => $payment->cancelled_at?->toIso8601String(),
                'cancel_reason' => $payment->cancel_reason,
                'items' => [],
            ]);

        $history = $debts->concat($payments)->sortByDesc('date')->values()->all();

        return response()->json($history);
    }

    private function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'has_discount' => 'nullable|boolean',
        ];
    }
}
