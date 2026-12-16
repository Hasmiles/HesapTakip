<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Income extends Model
{
    use HasFactory;

    protected $fillable = [
        'amount',
        'description',
        'date',
    ];

    protected $casts = [
        'date' => 'datetime',
        'amount' => 'decimal:2',
    ];

    /** Peşin satışta satılan ürünler; ek gelirde boştur. */
    public function items(): HasMany
    {
        return $this->hasMany(IncomeItem::class);
    }
}
