<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaterialAccount extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'balance',
        'archived_at',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'archived_at' => 'datetime',
    ];

    public function transactions(): HasMany
    {
        return $this->hasMany(MaterialTransaction::class)->orderBy('date', 'desc');
    }
}
