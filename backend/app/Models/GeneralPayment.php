<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Kira, vergi, muhasebe gibi düzenli ödemeler. Son ödeme günü (due_date)
 * gelene kadar bekler; "ödendi" denince paid_at dolar. repeat_monthly ise
 * ödendiğinde bir sonraki ayın kaydı aynı günle açılır.
 */
class GeneralPayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'title',
        'amount',
        'due_date',
        'is_paid',
        'repeat_monthly',
        'paid_at',
        'description',
        'expense_id',
        'next_payment_id',
    ];

    protected $casts = [
        'due_date' => 'date:Y-m-d',
        'paid_at' => 'date:Y-m-d',
        'is_paid' => 'boolean',
        'repeat_monthly' => 'boolean',
        'amount' => 'decimal:2',
    ];
}
