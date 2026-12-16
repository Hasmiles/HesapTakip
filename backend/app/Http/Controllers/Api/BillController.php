<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\Expense;
use App\Services\PayFromSafe;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BillController extends Controller
{
    /**
     * Display a listing of bills.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Bill::query();

        if ($request->has('status')) {
            $status = $request->input('status');
            if ($status === 'paid') {
                $query->where('is_paid', true);
            } elseif ($status === 'unpaid') {
                $query->where('is_paid', false);
            }
        }

        if ($request->has('type')) {
            $query->where('type', $request->input('type'));
        }

        $bills = $query->orderBy('due_date', 'asc')->get();

        return response()->json($bills);
    }

    /**
     * Store a newly created bill in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:elektrik,su,dogalgaz,internet,diger',
            'title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01|max:1000000',
            'due_date' => 'required|date',
            'is_paid' => 'nullable|boolean',
            'paid_at' => 'nullable|date',
        ]);

        $isPaid = $validated['is_paid'] ?? false;
        $paidAt = $isPaid ? ($validated['paid_at'] ?? Carbon::today()->toDateString()) : null;

        $bill = Bill::create([
            'type' => $validated['type'],
            'title' => $validated['title'],
            'amount' => $validated['amount'],
            'due_date' => $validated['due_date'],
            'is_paid' => $isPaid,
            'paid_at' => $paidAt,
        ]);

        return response()->json($bill, 201);
    }

    /**
     * Mark the specified bill as paid.
     */
    public function pay(Request $request, $id): JsonResponse
    {
        $bill = Bill::find($id);

        if (!$bill) {
            return response()->json(['message' => 'Fatura bulunamadı'], 404);
        }

        if ($bill->is_paid) {
            return response()->json(['message' => 'Bu fatura zaten ödenmiş.'], 422);
        }

        $validated = $request->validate([
            'paid_at' => 'nullable|date',
            'from_safe' => 'nullable|boolean',
        ]);
        $paidDate = $validated['paid_at'] ?? Carbon::today()->toDateString();

        $bill->update([
            'is_paid' => true,
            'paid_at' => $paidDate,
        ]);

        // Kasadaki nakitten ödendiyse kasaya gider olarak düşülür.
        if ($validated['from_safe'] ?? false) {
            $expense = PayFromSafe::record((float) $bill->amount, $bill->title, $paidDate);
            $bill->update(['expense_id' => $expense->id]);
        }

        return response()->json([
            'message' => 'Fatura ödendi olarak işaretlendi.',
            'bill' => $bill
        ]);
    }

    /** "Ödedim" geri alınır; kasadan düşüldüyse o gider de silinir. */
    public function unpay($id): JsonResponse
    {
        $bill = Bill::where('is_paid', true)->find($id);

        if (!$bill) {
            return response()->json(['message' => 'Ödenmiş fatura bulunamadı'], 404);
        }

        DB::transaction(function () use ($bill) {
            Expense::whereKey($bill->expense_id)->delete();
            $bill->update(['is_paid' => false, 'paid_at' => null, 'expense_id' => null]);
        });

        return response()->json($bill);
    }

    /**
     * Remove the specified bill from storage.
     */
    public function destroy($id): JsonResponse
    {
        $bill = Bill::find($id);

        if (!$bill) {
            return response()->json(['message' => 'Fatura bulunamadı'], 404);
        }

        $bill->delete();

        return response()->json(['message' => 'Fatura silindi']);
    }
}
