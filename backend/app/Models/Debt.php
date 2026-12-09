<?php

namespace App\Models;

use App\Models\Concerns\Cancellable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Debt extends Model
{
    use Cancellable, HasFactory;

    protected $fillable = [
        'customer_id',
        'total_amount',
        'description',
        'date',
    ];

    protected $casts = [
        'date' => 'datetime',
        'total_amount' => 'decimal:2',
    ];

    /**
     * Get the customer that owns the debt.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the items for the debt.
     */
    public function items(): HasMany
    {
        return $this->hasMany(DebtItem::class);
    }
}
