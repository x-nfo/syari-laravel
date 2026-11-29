<?php

namespace App\Models;

use App\Enums\OrderState;
use App\Enums\PromotionType;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property string|null $code
 * @property string $name
 * @property string|null $description
 * @property PromotionType $type
 * @property int $discount_value
 * @property int|null $max_discount_amount
 * @property int $min_order_amount
 * @property array<int, int>|null $target_product_ids
 * @property array<int, int>|null $target_collection_ids
 * @property array<int, int>|null $target_facet_value_ids
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property int|null $usage_limit
 * @property int|null $per_customer_limit
 * @property int $usage_count
 * @property bool $is_active
 * @property bool $is_flash_sale
 * @property string|null $flash_sale_badge
 * @property bool $combine_with_product_discounts
 * @property bool $combine_with_order_discounts
 * @property bool $combine_with_shipping_discounts
 * @property bool $exclude_sale_items
 * @property bool $is_cleaned_up
 */
#[Fillable([
    'vendure_id',
    'code',
    'name',
    'description',
    'type',
    'discount_value',
    'max_discount_amount',
    'min_order_amount',
    'target_product_ids',
    'target_collection_ids',
    'target_facet_value_ids',
    'starts_at',
    'ends_at',
    'usage_limit',
    'per_customer_limit',
    'usage_count',
    'is_active',
    'is_flash_sale',
    'flash_sale_badge',
    'combine_with_product_discounts',
    'combine_with_order_discounts',
    'combine_with_shipping_discounts',
    'exclude_sale_items',
    'is_cleaned_up',
])]
class Promotion extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = [
        'min_order_amount' => 0,
        'usage_count' => 0,
        'is_active' => true,
        'is_flash_sale' => false,
        'exclude_sale_items' => false,
        'is_cleaned_up' => false,
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $promotion): void {
            $isShipping = $promotion->type->isShipping();

            if (! array_key_exists('combine_with_product_discounts', $promotion->getAttributes())) {
                $promotion->combine_with_product_discounts = $isShipping;
            }
            if (! array_key_exists('combine_with_order_discounts', $promotion->getAttributes())) {
                $promotion->combine_with_order_discounts = $isShipping;
            }
            if (! array_key_exists('combine_with_shipping_discounts', $promotion->getAttributes())) {
                $promotion->combine_with_shipping_discounts = ! $isShipping;
            }
        });

        static::saving(static function (self $promotion): void {
            if ($promotion->code !== null) {
                $normalized = strtoupper(trim($promotion->code));
                $promotion->code = $normalized !== '' ? $normalized : null;
            }

            if ($promotion->type->isPercentage()) {
                $promotion->discount_value = min(100, max(0, $promotion->discount_value));
            } else {
                $promotion->discount_value = max(0, $promotion->discount_value);
            }

            if ($promotion->max_discount_amount !== null && $promotion->max_discount_amount <= 0) {
                $promotion->max_discount_amount = null;
            }
        });
    }

    public function allowsCombiningWithBucket(string $bucket): bool
    {
        return match ($bucket) {
            'product' => $this->combine_with_product_discounts,
            'order' => $this->combine_with_order_discounts,
            'shipping' => $this->combine_with_shipping_discounts,
            default => false,
        };
    }

    /**
     * Controlled stacking requires different buckets AND mutual opt-in from both promotions.
     */
    public function canCombineWith(self $other): bool
    {
        if ($this->id === $other->id) {
            return false;
        }

        $myBucket = $this->type->bucket();
        $otherBucket = $other->type->bucket();

        if ($myBucket === $otherBucket) {
            return false;
        }

        return $this->allowsCombiningWithBucket($otherBucket)
            && $other->allowsCombiningWithBucket($myBucket);
    }

    public function combinationSummary(): string
    {
        $bucket = $this->type->bucket();
        $allowed = [];

        if ($bucket !== 'product' && $this->combine_with_product_discounts) {
            $allowed[] = 'Produk';
        }
        if ($bucket !== 'order' && $this->combine_with_order_discounts) {
            $allowed[] = 'Order';
        }
        if ($bucket !== 'shipping' && $this->combine_with_shipping_discounts) {
            $allowed[] = 'Ongkir';
        }

        return $allowed !== [] ? implode(' + ', $allowed) : 'Eksklusif';
    }

    public function isAutomatic(): bool
    {
        return $this->code === null || trim($this->code) === '';
    }

    public function isActiveFlashSale(): bool
    {
        return $this->is_flash_sale
            && $this->isAutomatic()
            && ! $this->type->isShipping()
            && $this->ends_at !== null
            && $this->ends_at->isFuture()
            && $this->isCurrentlyValid();
    }

    public function isUpcomingFlashSale(): bool
    {
        return $this->is_flash_sale
            && $this->isAutomatic()
            && ! $this->type->isShipping()
            && $this->is_active
            && $this->starts_at !== null
            && $this->starts_at->isFuture()
            && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    public function flashSaleLabel(): string
    {
        $badge = trim((string) ($this->flash_sale_badge ?? ''));

        return $badge !== '' ? $badge : 'Flash Sale';
    }

    public function remainingQuota(): ?int
    {
        if ($this->usage_limit === null) {
            return null;
        }

        return max(0, $this->usage_limit - $this->usage_count);
    }

    public function isCurrentlyValid(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $now = now();

        if ($this->starts_at !== null && $this->starts_at->isFuture()) {
            return false;
        }

        if ($this->ends_at !== null && $this->ends_at->isBefore($now)) {
            return false;
        }

        if ($this->usage_limit !== null && $this->usage_count >= $this->usage_limit) {
            return false;
        }

        return true;
    }

    public function hasCustomerReachedLimit(?string $customerEmail, ?int $userId = null): bool
    {
        if ($this->per_customer_limit === null || $this->per_customer_limit <= 0) {
            return false;
        }

        $normalizedEmail = $customerEmail !== null ? strtolower(trim($customerEmail)) : '';
        if ($normalizedEmail === '' && $userId === null) {
            return false;
        }

        $usedCount = Order::query()
            ->whereNotIn('state', [OrderState::Cancelled, OrderState::Refunded])
            ->where(function ($query): void {
                $query->where('promotion_id', $this->id)
                    ->orWhereHas('appliedPromotions', fn ($sub) => $sub->where('promotion_id', $this->id));
            })
            ->where(static function ($query) use ($normalizedEmail, $userId): void {
                if ($userId !== null && $normalizedEmail !== '') {
                    $query->where('user_id', $userId)
                        ->orWhereRaw('LOWER(customer_email) = ?', [$normalizedEmail]);
                } elseif ($userId !== null) {
                    $query->where('user_id', $userId);
                } else {
                    $query->whereRaw('LOWER(customer_email) = ?', [$normalizedEmail]);
                }
            })
            ->count();

        return $usedCount >= $this->per_customer_limit;
    }

    public function formattedValue(): string
    {
        if ($this->type->isPercentage()) {
            $label = "{$this->discount_value}%";
            if ($this->max_discount_amount !== null && $this->max_discount_amount > 0) {
                $label .= ' (maks. Rp '.number_format($this->max_discount_amount, 0, ',', '.').')';
            }

            return $label;
        }

        if ($this->type->isShipping()) {
            if ($this->discount_value <= 0) {
                return 'Gratis Ongkir 100%';
            }

            return 'Ongkir maks. Rp '.number_format($this->discount_value, 0, ',', '.');
        }

        return 'Rp '.number_format($this->discount_value, 0, ',', '.');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PromotionType::class,
            'discount_value' => 'integer',
            'max_discount_amount' => 'integer',
            'min_order_amount' => 'integer',
            'target_product_ids' => 'array',
            'target_collection_ids' => 'array',
            'target_facet_value_ids' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'usage_limit' => 'integer',
            'per_customer_limit' => 'integer',
            'usage_count' => 'integer',
            'is_active' => 'boolean',
            'is_flash_sale' => 'boolean',
            'combine_with_product_discounts' => 'boolean',
            'combine_with_order_discounts' => 'boolean',
            'combine_with_shipping_discounts' => 'boolean',
            'exclude_sale_items' => 'boolean',
            'is_cleaned_up' => 'boolean',
        ];
    }
}
