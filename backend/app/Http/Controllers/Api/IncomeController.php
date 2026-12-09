<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Income;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;

class IncomeController extends Controller
{
    /**
     * Display a listing of incomes.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['date' => 'nullable|date']);

        $query = Income::query();

        if ($request->filled('date')) {
            $date = Carbon::parse($request->input('date'));
            $query->whereBetween('date', [$date->copy()->startOfDay(), $date->copy()->endOfDay()]);
        }

        $incomes = $query->orderBy('date', 'desc')->get();

        return response()->json($incomes);
    }

    /**
     * Store a newly created income in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01|max:1000000',
            'description' => 'required|string|max:255',
            'date' => 'nullable|date',
        ]);

        $date = isset($validated['date']) ? Carbon::parse($validated['date']) : Carbon::now();

        $income = Income::create([
            'amount' => $validated['amount'],
            'description' => $validated['description'],
            'date' => $date,
        ]);

        return response()->json($income, 201);
    }

    /**
     * Remove the specified income from storage.
     */
    public function destroy($id): JsonResponse
    {
        $income = Income::find($id);

        if (!$income) {
            return response()->json(['message' => 'Gelir kaydı bulunamadı.'], 404);
        }

        $income->delete();

        return response()->json(['message' => 'Gelir kaydı silindi.']);
    }
}
