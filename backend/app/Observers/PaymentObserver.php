<?php

namespace App\Observers;

use App\Models\Payment;

class PaymentObserver
{
    /**
     * Handle the Payment "created" event.
     */
    public function created(Payment $payment): void
    {
        $customer = $payment->customer;
        if ($customer) {
            $customer->balance -= $payment->amount;
            $customer->save();
        }
    }

    /**
     * Handle the Payment "updated" event.
     */
    public function updated(Payment $payment): void
    {
        $customer = $payment->customer;
        if ($customer) {
            $oldAmount = $payment->getOriginal('amount') ?? 0;
            $newAmount = $payment->amount;
            $customer->balance -= ($newAmount - $oldAmount);
            $customer->save();
        }
    }

    /**
     * Handle the Payment "deleted" event.
     */
    public function deleted(Payment $payment): void
    {
        $customer = $payment->customer;
        if ($customer) {
            $customer->balance += $payment->amount;
            $customer->save();
        }
    }
}
