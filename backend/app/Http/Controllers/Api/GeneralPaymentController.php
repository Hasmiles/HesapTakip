<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GeneralPayment;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;

class GeneralPaymentController extends Controller
{
    /**
     * Display a listing of general payments.
     */
    public function index(Request $request): JsonResponse
    {
        $query = GeneralPayment::query();

        if ($request->has('type')) {
            $query->where('type', $request->input('type'));
        }

        $payments = $query->orderBy('paid_at', 'desc')->get();

        return response()->json($payments);
    }

    /**
     * Store a newly created general payment in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:kira,vergi,muhasebe,diger',
            'title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01|max:1000000',
            'paid_at' => 'required|date',
            'description' => 'nullable|string|max:500',
        ]);

        $payment = GeneralPayment::create([
            'type' => $validated['type'],
            'title' => $validated['title'],
            'amount' => $validated['amount'],
            'paid_at' => $validated['paid_at'],
            'description' => $validated['description'] ?? null,
        ]);

        return response()->json($payment, 201);
    }

    /**
     * Remove the specified general payment from storage.
     */
    public function destroy($id): JsonResponse
    {
        $payment = GeneralPayment::find($id);

        if (!$payment) {
            return response()->json(['message' => 'Ödeme kaydı bulunamadı'], 404);
        }

        $payment->delete();

        return response()->json(['message' => 'Ödeme kaydı silindi']);
    }
}
