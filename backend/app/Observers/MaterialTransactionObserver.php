<?php

namespace App\Observers;

use App\Models\MaterialTransaction;

class MaterialTransactionObserver
{
    /**
     * Handle the MaterialTransaction "created" event.
     */
    public function created(MaterialTransaction $transaction): void
    {
        $account = $transaction->account;
        if ($account) {
            if ($transaction->type === 'purchase') {
                $account->balance += $transaction->amount;
            } elseif ($transaction->type === 'payment') {
                $account->balance -= $transaction->amount;
            }
            $account->save();
        }
    }

    /**
     * Handle the MaterialTransaction "deleted" event.
     */
    public function deleted(MaterialTransaction $transaction): void
    {
        $account = $transaction->account;
        if ($account) {
            if ($transaction->type === 'purchase') {
                $account->balance -= $transaction->amount;
            } elseif ($transaction->type === 'payment') {
                $account->balance += $transaction->amount;
            }
            $account->save();
        }
    }
}
