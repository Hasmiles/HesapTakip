<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\GeneralPayment;
use App\Services\PayFromSafe;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Kira, vergi, muhasebe. Kayıt girilince ödeme yapılmış sayılmaz: son ödeme
 * gününe kadar bekler, "Ödendi" denince kapanır. Her ay tekrarlayanlarda
 * (kira gibi) ödenince bir sonraki ayın kaydı aynı günle açılır.
 */
class GeneralPaymentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = GeneralPayment::query();

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->input('status') === 'paid') {
            $query->where('is_paid', true);
        } elseif ($request->input('status') === 'unpaid') {
            $query->where('is_paid', false);
        }

        // Bekleyenler önce (son ödeme yakın olan en üstte), sonra ödenenler (yeni olan üstte).
        $payments = $query->orderBy('is_paid')
            ->orderByRaw('CASE WHEN is_paid = 0 THEN due_date END ASC')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get();

        return response()->json($payments);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:kira,vergi,muhasebe,diger',
            'title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01|max:1000000',
            'due_date' => 'required|date',
            'repeat_monthly' => 'nullable|boolean',
            'description' => 'nullable|string|max:500',
        ]);

        $payment = GeneralPayment::create([
            'type' => $validated['type'],
            'title' => $validated['title'],
            'amount' => $validated['amount'],
            'due_date' => $validated['due_date'],
            'repeat_monthly' => $validated['repeat_monthly'] ?? false,
            'is_paid' => false,
            'paid_at' => null,
            'description' => $validated['description'] ?? null,
        ]);

        return response()->json($payment, 201);
    }

    /**
     * Ödendi olarak işaretle. from_safe: kasadaki nakitten ödendi, kasaya gider yazılır.
     * Aylık tekrarlıysa bir sonraki ayın kaydı açılır ve cevapta `next` olarak döner.
     */
    public function pay(Request $request, $id): JsonResponse
    {
        $payment = GeneralPayment::find($id);

        if (! $payment) {
            return response()->json(['message' => 'Ödeme kaydı bulunamadı'], 404);
        }
        if ($payment->is_paid) {
            return response()->json(['message' => 'Bu ödeme zaten yapılmış.'], 422);
        }

        $validated = $request->validate([
            'paid_at' => 'nullable|date',
            'from_safe' => 'nullable|boolean',
        ]);
        $paidDate = $validated['paid_at'] ?? Carbon::today()->toDateString();

        $next = DB::transaction(function () use ($payment, $paidDate, $validated) {
            $payment->update(['is_paid' => true, 'paid_at' => $paidDate]);

            if ($validated['from_safe'] ?? false) {
                $expense = PayFromSafe::record((float) $payment->amount, $payment->title, $paidDate);
                $payment->update(['expense_id' => $expense->id]);
            }

            if (! $payment->repeat_monthly) {
                return null;
            }

            $next = GeneralPayment::create([
                'type' => $payment->type,
                'title' => $payment->title,
                'amount' => $payment->amount,
                'due_date' => $payment->due_date->copy()->addMonthNoOverflow()->toDateString(),
                'repeat_monthly' => true,
                'is_paid' => false,
                'description' => $payment->description,
            ]);
            $payment->update(['next_payment_id' => $next->id]);

            return $next;
        });

        return response()->json([
            'message' => 'Ödendi olarak işaretlendi.',
            'payment' => $payment->fresh(),
            'next' => $next,
        ]);
    }

    /** "Ödedim" geri alınır: kasadan düşülen gider ve açılan sonraki ay da silinir. */
    public function unpay($id): JsonResponse
    {
        $payment = GeneralPayment::where('is_paid', true)->find($id);

        if (! $payment) {
            return response()->json(['message' => 'Ödenmiş kayıt bulunamadı'], 404);
        }

        $next = $payment->next_payment_id ? GeneralPayment::find($payment->next_payment_id) : null;
        if ($next?->is_paid) {
            return response()->json(['message' => 'Sonraki ay da ödenmiş. Önce onu geri alın.'], 422);
        }

        DB::transaction(function () use ($payment, $next) {
            Expense::whereKey($payment->expense_id)->delete();
            $next?->delete();
            $payment->update(['is_paid' => false, 'paid_at' => null, 'expense_id' => null, 'next_payment_id' => null]);
        });

        return response()->json($payment);
    }

    public function destroy($id): JsonResponse
    {
        $payment = GeneralPayment::find($id);

        if (! $payment) {
            return response()->json(['message' => 'Ödeme kaydı bulunamadı'], 404);
        }

        $payment->delete();

        return response()->json(['message' => 'Ödeme kaydı silindi']);
    }
}
