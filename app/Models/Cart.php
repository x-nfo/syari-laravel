<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string|null $session_id
 * @property int|null $user_id
 * @property string|null $coupon_code
 * @property array<int, string>|null $coupon_codes
 * @property string|null $rajaongkir_destination_id
 * @property string|null $shipping_courier
 * @property string|null $shipping_service
 * @property int $shipping_cost
 * @property string|null $shipping_etd
 */
#[Fillable([
    'session_id',
    'user_id',
    'coupon_code',
    'coupon_codes',
    'rajaongkir_destination_id',
    'shipping_courier',
    'shipping_service',
    'shipping_cost',
    'shipping_etd',
])]
class Cart extends Model
{
    /**
     * Return a deduplicated list of uppercase coupon codes attached to this cart.
     * Falls back to legacy single coupon_code column when coupon_codes is empty.
     *
     * @return array<int, string>
     */
    public function normalizedCouponCodes(): array
    {
        $codes = [];

        if (is_array($this->coupon_codes)) {
            foreach ($this->coupon_codes as $code) {
                $normalized = strtoupper(trim((string) $code));
                if ($normalized !== '' && ! in_array($normalized, $codes, true)) {
                    $codes[] = $normalized;
                }
            }
        }

        if ($codes === [] && $this->coupon_code !== null) {
            $legacy = strtoupper(trim($this->coupon_code));
            if ($legacy !== '') {
                $codes[] = $legacy;
            }
        }

        return $codes;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<CartItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'coupon_codes' => 'array',
            'shipping_cost' => 'integer',
        ];
    }
}
