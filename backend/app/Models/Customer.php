<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'phone',
        'email',
        'balance',
        'has_discount',
        'archived_at',
    ];

    protected $casts = [
        'has_discount' => 'boolean',
        'balance' => 'decimal:2',
        'archived_at' => 'datetime',
    ];

    /**
     * Get the debts for the customer.
     */
    public function debts(): HasMany
    {
        return $this->hasMany(Debt::class);
    }

    /**
     * Get the payments for the customer.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
