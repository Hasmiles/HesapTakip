<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DailySafe extends Model
{
    use HasFactory;

    protected $fillable = [
        'date',
        'opening_balance',
        'notes',
        'expected_amount',
        'counted_amount',
        'closed_at',
    ];

    protected $casts = [
        'date' => 'date',
        'opening_balance' => 'decimal:2',
        'expected_amount' => 'decimal:2',
        'counted_amount' => 'decimal:2',
        'closed_at' => 'datetime',
    ];
}
