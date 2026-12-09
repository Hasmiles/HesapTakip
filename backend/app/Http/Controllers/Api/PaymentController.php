<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    /**
     * Müşteriden tahsilat alır.
     */
    public function store(Request $request, $customerId): JsonResponse
    {
        $customer = Customer::find($customerId);

        if (! $customer) {
            return response()->json(['message' => 'Müşteri bulunamadı.'], 404);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01|max:1000000',
            'payment_method' => 'sometimes|string|in:cash,credit_card,bank_transfer',
            'description' => 'nullable|string|max:255',
            'date' => 'nullable|date',
        ]);

        $date = isset($validated['date']) ? Carbon::parse($validated['date']) : Carbon::now();

        $payment = DB::transaction(fn () => Payment::create([
            'customer_id' => $customer->id,
            'amount' => round((float) $validated['amount'], 2),
            'payment_method' => $validated['payment_method'] ?? 'cash',
            'description' => $validated['description'] ?? null,
            'date' => $date,
        ]));

        return response()->json($payment, 201);
    }

    /**
     * Tahsilatı iptal eder. Kayıt silinmez; bakiye observer üzerinden geri alınır.
     */
    public function cancel(Request $request, $customerId, $paymentId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);

        // Satır kilitlenir: aynı kayıt aynı anda iki kez iptal edilirse
        // bakiye iki kez geri alınmasın.
        $error = DB::transaction(function () use ($customerId, $paymentId, $validated) {
            $payment = Payment::withCancelled()
                ->where('customer_id', $customerId)
                ->lockForUpdate()
                ->find($paymentId);

            if (! $payment) {
                return response()->json(['message' => 'Tahsilat bulunamadı.'], 404);
            }

            if ($payment->isCancelled()) {
                return response()->json(['message' => 'Bu tahsilat zaten iptal edilmiş.'], 422);
            }

            $payment->update([
                'cancelled_at' => Carbon::now(),
                'cancel_reason' => $validated['reason'] ?? null,
            ]);

            return null;
        });

        if ($error) {
            return $error;
        }

        return response()->json([
            'message' => 'Tahsilat iptal edildi.',
            'customer' => Customer::find($customerId),
        ]);
    }
}
