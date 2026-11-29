<?php

namespace App\Models;

use App\Enums\StockMovementType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable stock ledger entry (Kartu Stok).
 *
 * @property int $id
 * @property int $product_variant_id
 * @property StockMovementType $type
 * @property int $quantity_delta
 * @property int $stock_before
 * @property int $stock_after
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property string|null $reason
 * @property int|null $user_id
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'product_variant_id',
    'type',
    'quantity_delta',
    'stock_before',
    'stock_after',
    'reference_type',
    'reference_id',
    'reason',
    'user_id',
    'created_at',
])]
class StockMovement extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity_delta' => 'integer',
            'stock_before' => 'integer',
            'stock_after' => 'integer',
            'reference_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
