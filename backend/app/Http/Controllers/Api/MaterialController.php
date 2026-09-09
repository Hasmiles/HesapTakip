<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MaterialAccount;
use App\Models\MaterialTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;

class MaterialController extends Controller
{
    /**
     * Display a listing of material accounts and their current balances.
     */
    public function index(): JsonResponse
    {
        $accounts = MaterialAccount::withCount('transactions')->get();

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
            'amount' => 'required|numeric|min:0.01',
            'description' => 'nullable|string|max:255',
            'date' => 'nullable|date',
        ]);

        $date = isset($validated['date']) ? Carbon::parse($validated['date']) : Carbon::now();

        $transaction = MaterialTransaction::create([
            'material_account_id' => $account->id,
            'type' => $validated['type'],
            'amount' => $validated['amount'],
            'description' => $validated['description'] ?? null,
            'date' => $date,
        ]);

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

        $account->delete();

        return response()->json(['message' => 'Malzeme hesabı silindi']);
    }
}
