<?php

namespace App\Observers;

use App\Models\Customer;
use App\Models\Debt;

/**
 * Adisyonlar müşteri bakiyesini artırır.
 *
 * Bakiye `increment()` ile tek bir SQL ifadesinde güncellenir; böylece aynı
 * anda gelen iki kayıt birbirinin üzerine yazmaz. İptal edilen adisyon
 * bakiyeye 0 olarak sayılır.
 */
class DebtObserver
{
    public function created(Debt $debt): void
    {
        $this->apply($debt, $debt->effectiveAmount(null, $debt->total_amount));
    }

    public function updated(Debt $debt): void
    {
        $old = $debt->effectiveAmount(
            $debt->getOriginal('cancelled_at') !== null,
            $debt->getOriginal('total_amount')
        );
        $new = $debt->effectiveAmount(null, $debt->total_amount);

        $this->apply($debt, $new - $old);
    }

    public function deleted(Debt $debt): void
    {
        $this->apply($debt, -$debt->effectiveAmount(null, $debt->total_amount));
    }

    private function apply(Debt $debt, float $delta): void
    {
        if (abs($delta) < 0.005) {
            return;
        }

        Customer::whereKey($debt->customer_id)->increment('balance', round($delta, 2));
    }
}
