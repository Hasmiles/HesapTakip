<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GeneralPayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'title',
        'amount',
        'paid_at',
        'description',
    ];

    protected $casts = [
        'paid_at' => 'date',
        'amount' => 'decimal:2',
    ];
}
