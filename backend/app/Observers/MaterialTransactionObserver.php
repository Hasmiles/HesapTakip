<?php

namespace App\Observers;

use App\Models\MaterialAccount;
use App\Models\MaterialTransaction;

/**
 * Malzeme alımı cari borcu artırır, tedarikçiye ödeme azaltır.
 * Bakiye tek SQL ifadesiyle (atomik) güncellenir.
 */
class MaterialTransactionObserver
{
    public function created(MaterialTransaction $transaction): void
    {
        $this->apply($transaction, $this->signed($transaction->type, $transaction->amount));
    }

    public function updated(MaterialTransaction $transaction): void
    {
        $old = $this->signed($transaction->getOriginal('type'), $transaction->getOriginal('amount'));
        $new = $this->signed($transaction->type, $transaction->amount);

        $this->apply($transaction, $new - $old);
    }

    public function deleted(MaterialTransaction $transaction): void
    {
        $this->apply($transaction, -$this->signed($transaction->type, $transaction->amount));
    }

    private function signed(?string $type, $amount): float
    {
        return match ($type) {
            'purchase' => (float) $amount,
            'payment' => -(float) $amount,
            default => 0.0,
        };
    }

    private function apply(MaterialTransaction $transaction, float $delta): void
    {
        if (abs($delta) < 0.005) {
            return;
        }

        MaterialAccount::whereKey($transaction->material_account_id)->increment('balance', round($delta, 2));
    }
}
