<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\GeneralPayment;
use Illuminate\Http\JsonResponse;

/**
 * Ödenmemiş her şey (fatura, kira, vergi, muhasebe), son ödeme gününe göre.
 * Telefon bu listeyle günlük hatırlatmaları kurar; Özet ekranı da yaklaşanları gösterir.
 */
class UpcomingPaymentController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $bills = Bill::where('is_paid', false)->get()->map(fn (Bill $b) => [
            'kind' => 'bill',
            'id' => $b->id,
            'type' => $b->type,
            'title' => $b->title,
            'amount' => round((float) $b->amount, 2),
            'due_date' => $b->due_date->toDateString(),
        ]);

        $general = GeneralPayment::where('is_paid', false)->whereNotNull('due_date')->get()
            ->map(fn (GeneralPayment $g) => [
                'kind' => 'general',
                'id' => $g->id,
                'type' => $g->type,
                'title' => $g->title,
                'amount' => round((float) $g->amount, 2),
                'due_date' => $g->due_date->toDateString(),
            ]);

        return response()->json(
            $bills->concat($general)->sortBy('due_date')->values()
        );
    }
}
