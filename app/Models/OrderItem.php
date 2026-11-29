<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property int|null $product_id
 * @property int|null $product_variant_id
 * @property string $product_name
 * @property string $variant_name
 * @property string $sku
 * @property int $unit_price
 * @property int $discount_amount
 * @property int $quantity
 * @property int $line_total
 * @property float $tax_rate
 * @property int $tax_amount
 * @property int $weight
 * @property string|null $image_url
 */
#[Fillable([
    'order_id',
    'product_id',
    'product_variant_id',
    'product_name',
    'variant_name',
    'sku',
    'unit_price',
    'discount_amount',
    'quantity',
    'line_total',
    'tax_rate',
    'tax_amount',
    'weight',
    'image_url',
])]
class OrderItem extends Model
{
    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price' => 'integer',
            'discount_amount' => 'integer',
            'quantity' => 'integer',
            'line_total' => 'integer',
            'tax_rate' => 'float',
            'tax_amount' => 'integer',
            'weight' => 'integer',
        ];
    }
}
