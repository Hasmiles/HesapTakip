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
    ];

    protected $casts = [
        'date' => 'date',
        'opening_balance' => 'decimal:2',
    ];
}
