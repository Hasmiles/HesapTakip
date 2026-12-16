<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Bill extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'title',
        'amount',
        'due_date',
        'is_paid',
        'paid_at',
        'expense_id',
    ];

    protected $casts = [
        'due_date' => 'date:Y-m-d',
        'paid_at' => 'date:Y-m-d',
        'is_paid' => 'boolean',
        'amount' => 'decimal:2',
    ];
}
