<?php

namespace App\Models;

use App\Enums\PromotionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property int|null $promotion_id
 * @property string|null $code
 * @property string $name
 * @property PromotionType $type
 * @property string $bucket
 * @property bool $is_automatic
 * @property int $discount_amount
 */
#[Fillable([
    'order_id',
    'promotion_id',
    'code',
    'name',
    'type',
    'bucket',
    'is_automatic',
    'discount_amount',
])]
class OrderPromotion extends Model
{
    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Promotion, $this>
     */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PromotionType::class,
            'is_automatic' => 'boolean',
            'discount_amount' => 'integer',
        ];
    }
}
