<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * İptal edilebilir kayıtlar (adisyon, tahsilat).
 *
 * Varsayılan sorgular iptal edilenleri dışarıda bırakır; böylece toplamlar,
 * kasa ve özet ekranı iptalleri otomatik olarak saymaz. Geçmiş listesi gibi
 * iptalleri de göstermesi gereken yerler `withCancelled()` kullanır.
 */
trait Cancellable
{
    public const SCOPE_NOT_CANCELLED = 'not_cancelled';

    public static function bootCancellable(): void
    {
        static::addGlobalScope(self::SCOPE_NOT_CANCELLED, function (Builder $query) {
            $query->whereNull($query->getModel()->getTable() . '.cancelled_at');
        });
    }

    public function initializeCancellable(): void
    {
        $this->mergeFillable(['cancelled_at', 'cancel_reason']);
        $this->mergeCasts(['cancelled_at' => 'datetime']);
    }

    public function scopeWithCancelled(Builder $query): Builder
    {
        return $query->withoutGlobalScope(self::SCOPE_NOT_CANCELLED);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * Bakiyeye etki eden tutar: iptal edildiyse 0.
     */
    public function effectiveAmount(?bool $cancelled = null, $amount = null): float
    {
        $cancelled ??= $this->isCancelled();

        return $cancelled ? 0.0 : (float) $amount;
    }
}
