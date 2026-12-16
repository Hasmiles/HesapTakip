<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncomeItem extends Model
{
    protected $fillable = ['income_id', 'product_id', 'quantity', 'price_at_time', 'total_price'];

    protected $casts = [
        'price_at_time' => 'decimal:2',
        'total_price' => 'decimal:2',
        'quantity' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
