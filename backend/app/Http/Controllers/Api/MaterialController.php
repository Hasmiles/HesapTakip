<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MaterialAccount;
use App\Models\MaterialTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class MaterialController extends Controller
{
    /**
     * Display a listing of material accounts and their current balances.
     */
    public function index(Request $request): JsonResponse
    {
        // Arşivdekiler varsayılan olarak gizli; ?archived=1 sadece arşivdekileri getirir.
        $accounts = MaterialAccount::withCount('transactions')
            ->when(
                $request->boolean('archived'),
                fn ($q) => $q->whereNotNull('archived_at'),
                fn ($q) => $q->whereNull('archived_at')
            )
            ->orderBy('name')
            ->get();

        return response()->json($accounts);
    }

    /**
     * Store a newly created material account (e.g. "Çay ve Türevleri").
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:material_accounts,name',
        ]);

        $account = MaterialAccount::create([
            'name' => $validated['name'],
            'balance' => 0.00,
        ]);

        return response()->json($account, 201);
    }

    /**
     * Display transaction history for a specific material account.
     */
    public function history($id): JsonResponse
    {
        $account = MaterialAccount::find($id);

        if (!$account) {
            return response()->json(['message' => 'Malzeme hesabı bulunamadı'], 404);
        }

        $transactions = $account->transactions()->orderBy('date', 'desc')->get();

        return response()->json([
            'account' => $account,
            'transactions' => $transactions,
        ]);
    }

    /**
     * Add a transaction (purchase or payment) to a material account.
     */
    public function addTransaction(Request $request, $id): JsonResponse
    {
        $account = MaterialAccount::find($id);

        if (!$account) {
            return response()->json(['message' => 'Malzeme hesabı bulunamadı'], 404);
        }

        $validated = $request->validate([
            'type' => 'required|string|in:purchase,payment',
            'amount' => 'required|numeric|min:0.01|max:1000000',
            'description' => 'nullable|string|max:255',
            'date' => 'nullable|date',
        ]);

        $date = isset($validated['date']) ? Carbon::parse($validated['date']) : Carbon::now();

        $transaction = DB::transaction(fn () => MaterialTransaction::create([
            'material_account_id' => $account->id,
            'type' => $validated['type'],
            'amount' => round((float) $validated['amount'], 2),
            'description' => $validated['description'] ?? null,
            'date' => $date,
        ]));

        // Refresh account to get updated balance from observer
        $account->refresh();

        return response()->json([
            'message' => $validated['type'] === 'purchase' ? 'Malzeme alımı kaydedildi.' : 'Tedarikçi ödemesi kaydedildi.',
            'transaction' => $transaction,
            'account' => $account,
        ], 201);
    }

    /**
     * Remove the specified material account.
     */
    public function destroy($id): JsonResponse
    {
        $account = MaterialAccount::find($id);

        if (!$account) {
            return response()->json(['message' => 'Malzeme hesabı bulunamadı'], 404);
        }

        // Hareketi olan hesap silinmez, arşivlenir. Aksi halde cascade yüzünden
        // tüm alım ve ödeme geçmişi de silinirdi.
        if ($account->transactions()->exists()) {
            $account->update(['archived_at' => Carbon::now()]);

            return response()->json([
                'message' => 'Hesabın geçmiş hareketleri olduğu için silinmedi, arşive kaldırıldı.',
                'archived' => true,
            ]);
        }

        $account->delete();

        return response()->json(['message' => 'Malzeme hesabı silindi.', 'archived' => false]);
    }

    /**
     * Arşivdeki malzeme hesabını geri getirir.
     */
    public function unarchive($id): JsonResponse
    {
        $account = MaterialAccount::find($id);

        if (! $account) {
            return response()->json(['message' => 'Malzeme hesabı bulunamadı'], 404);
        }

        $account->update(['archived_at' => null]);

        return response()->json(['message' => 'Malzeme hesabı arşivden çıkarıldı.', 'account' => $account]);
    }
}
