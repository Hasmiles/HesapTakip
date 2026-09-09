<?php

namespace App\Observers;

use App\Models\Debt;

class DebtObserver
{
    /**
     * Handle the Debt "created" event.
     */
    public function created(Debt $debt): void
    {
        $customer = $debt->customer;
        if ($customer) {
            $customer->balance += $debt->total_amount;
            $customer->save();
        }
    }

    /**
     * Handle the Debt "updated" event.
     */
    public function updated(Debt $debt): void
    {
        $customer = $debt->customer;
        if ($customer) {
            $oldTotal = $debt->getOriginal('total_amount') ?? 0;
            $newTotal = $debt->total_amount;
            $customer->balance += ($newTotal - $oldTotal);
            $customer->save();
        }
    }

    /**
     * Handle the Debt "deleted" event.
     */
    public function deleted(Debt $debt): void
    {
        $customer = $debt->customer;
        if ($customer) {
            $customer->balance -= $debt->total_amount;
            $customer->save();
        }
    }
}
