<?php

namespace App\Services;

use App\Models\Expense;
use Carbon\Carbon;

/**
 * Fatura, kira gibi bir ödeme kasadaki nakitten yapıldıysa kasaya gider
 * olarak yazılır; böylece gün sonunda kasada olması gereken para doğru çıkar.
 */
class PayFromSafe
{
    public static function record(float $amount, string $title, ?string $paidAt = null): Expense
    {
        $date = $paidAt && ! Carbon::parse($paidAt)->isToday()
            ? Carbon::parse($paidAt)->setTime(12, 0)
            : Carbon::now();

        return Expense::create([
            'amount' => $amount,
            'description' => $title . ' (kasadan ödendi)',
            'date' => $date,
        ]);
    }
}
