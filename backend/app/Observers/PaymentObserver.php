<?php

namespace App\Observers;

use App\Models\Customer;
use App\Models\Payment;

/**
 * Tahsilatlar müşteri bakiyesini azaltır. Ayrıntılar için DebtObserver.
 */
class PaymentObserver
{
    public function created(Payment $payment): void
    {
        $this->apply($payment, -$payment->effectiveAmount(null, $payment->amount));
    }

    public function updated(Payment $payment): void
    {
        $old = $payment->effectiveAmount(
            $payment->getOriginal('cancelled_at') !== null,
            $payment->getOriginal('amount')
        );
        $new = $payment->effectiveAmount(null, $payment->amount);

        $this->apply($payment, -($new - $old));
    }

    public function deleted(Payment $payment): void
    {
        $this->apply($payment, $payment->effectiveAmount(null, $payment->amount));
    }

    private function apply(Payment $payment, float $delta): void
    {
        if (abs($delta) < 0.005) {
            return;
        }

        Customer::whereKey($payment->customer_id)->increment('balance', round($delta, 2));
    }
}
