<?php

namespace App\Models;

use App\Enums\ReviewState;
use App\Filament\Resources\ProductReviews\ProductReviewResource;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property int $product_id
 * @property int|null $user_id
 * @property int|null $order_id
 * @property string|null $author_name
 * @property string $summary
 * @property string $body
 * @property int $rating
 * @property bool $is_verified_purchase
 * @property ReviewState $state
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'vendure_id',
    'product_id',
    'user_id',
    'order_id',
    'author_name',
    'summary',
    'body',
    'rating',
    'is_verified_purchase',
    'state',
])]
class ProductReview extends Model
{
    use Auditable;

    protected static function booted(): void
    {
        static::saved(static function (self $review): void {
            if ($review->wasRecentlyCreated || $review->wasChanged('state')) {
                ProductReviewResource::clearNavigationBadgeCache();
            }
        });

        static::deleted(static function (): void {
            ProductReviewResource::clearNavigationBadgeCache();
        });
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_verified_purchase' => 'boolean',
            'state' => ReviewState::class,
        ];
    }
}
