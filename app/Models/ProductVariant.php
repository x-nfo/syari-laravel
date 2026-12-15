<?php

namespace App\Models;

use App\Filament\Resources\Inventory\InventoryResource;
use App\Models\Concerns\Auditable;
use App\Support\MediaHelper;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property int $product_id
 * @property string $sku
 * @property array<string, string> $name
 * @property int $price
 * @property int|null $compare_at_price
 * @property int $stock_on_hand
 * @property bool $track_inventory
 * @property int $low_stock_threshold
 * @property int $weight
 * @property int|null $length
 * @property int|null $width
 * @property int|null $height
 * @property int|null $featured_asset_id
 * @property string|null $image_path
 * @property bool $is_enabled
 */
#[Fillable([
    'vendure_id',
    'product_id',
    'sku',
    'name',
    'price',
    'compare_at_price',
    'stock_on_hand',
    'track_inventory',
    'low_stock_threshold',
    'weight',
    'length',
    'width',
    'height',
    'featured_asset_id',
    'image_asset_id',
    'image_path',
    'is_enabled',
])]
class ProductVariant extends Model
{
    use Auditable, HasTranslations, SoftDeletes;

    protected static function booted(): void
    {
        static::saved(static function (self $variant): void {
            if ($variant->wasRecentlyCreated || $variant->wasChanged(['track_inventory', 'is_enabled', 'stock_on_hand', 'low_stock_threshold'])) {
                InventoryResource::clearNavigationBadgeCache();
            }
        });

        static::deleted(static function (): void {
            InventoryResource::clearNavigationBadgeCache();
        });

        static::restored(static function (): void {
            InventoryResource::clearNavigationBadgeCache();
        });
    }

    /** @var array<int, string> */
    public array $translatable = ['name'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'price' => 0,
        'stock_on_hand' => 0,
        'track_inventory' => true,
        'low_stock_threshold' => 5,
        'weight' => 0,
        'is_enabled' => true,
    ];

    public function imageUrl(): ?string
    {
        return $this->ownImageUrl() ?? $this->product?->primaryImageUrl();
    }

    /**
     * Photo stored directly on this variant (library asset, uploaded path, or featured asset).
     */
    public function ownImageUrl(): ?string
    {
        if ($this->imageAsset !== null) {
            return $this->imageAsset->sourceUrl();
        }

        if ($this->image_path !== null && $this->image_path !== '') {
            return MediaHelper::url($this->image_path);
        }

        if ($this->featuredAsset !== null) {
            return $this->featuredAsset->sourceUrl();
        }

        return $this->assets->first()?->sourceUrl();
    }

    /**
     * @return array<int, string>
     */
    public function galleryUrls(): array
    {
        $urls = [];

        $own = $this->ownImageUrl();
        if ($own !== null) {
            $urls[] = $own;
        }

        foreach ($this->assets as $asset) {
            $urls[] = $asset->sourceUrl();
        }

        return array_values(array_unique($urls));
    }

    /**
     * Variant weight overrides parent product weight when positive.
     */
    public function effectiveWeight(): int
    {
        if ($this->weight > 0) {
            return $this->weight;
        }

        return (int) ($this->product->weight ?? 0);
    }

    public function hasStockFor(int $quantity): bool
    {
        if (! $this->track_inventory) {
            return true;
        }

        return $this->stock_on_hand >= $quantity;
    }

    public function isLowStock(): bool
    {
        return $this->track_inventory && $this->stock_on_hand > 0 && $this->stock_on_hand <= $this->low_stock_threshold;
    }

    public function isOutOfStock(): bool
    {
        return $this->track_inventory && $this->stock_on_hand <= 0;
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function featuredAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'featured_asset_id');
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function imageAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'image_asset_id');
    }

    /**
     * @return BelongsToMany<Asset, $this>
     */
    public function assets(): BelongsToMany
    {
        return $this->belongsToMany(Asset::class, 'product_variant_assets')
            ->withPivot('sort_order')
            ->orderByPivot('sort_order');
    }

    /**
     * @return BelongsToMany<OptionValue, $this>
     */
    public function optionValues(): BelongsToMany
    {
        return $this->belongsToMany(OptionValue::class, 'option_value_product_variant');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'compare_at_price' => 'integer',
            'stock_on_hand' => 'integer',
            'track_inventory' => 'boolean',
            'low_stock_threshold' => 'integer',
            'weight' => 'integer',
            'length' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'is_enabled' => 'boolean',
        ];
    }
}
