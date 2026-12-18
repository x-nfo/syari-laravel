<?php

namespace App\Models;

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
 * @property string $slug
 * @property array<string, string> $name
 * @property array<string, string>|null $description
 * @property int|null $featured_asset_id
 * @property string|null $image_path
 * @property array<int, string>|null $gallery_paths
 * @property int $weight
 * @property int|null $length
 * @property int|null $width
 * @property int|null $height
 * @property bool $is_enabled
 * @property bool $is_featured
 * @property int|null $size_guide_id
 */
#[Fillable([
    'vendure_id',
    'slug',
    'name',
    'description',
    'featured_asset_id',
    'image_asset_id',
    'image_path',
    'gallery_paths',
    'weight',
    'length',
    'width',
    'height',
    'is_enabled',
    'is_featured',
    'size_guide_id',
])]
class Product extends Model
{
    use Auditable, HasTranslations, SoftDeletes;

    /** @var array<int, string> */
    public array $translatable = ['name', 'description'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'weight' => 0,
        'is_enabled' => true,
        'is_featured' => false,
    ];

    public function primaryImageUrl(bool $preferPreview = false): ?string
    {
        if ($this->imageAsset !== null) {
            return $preferPreview ? $this->imageAsset->url(true) : $this->imageAsset->sourceUrl();
        }

        if ($this->image_path !== null && $this->image_path !== '') {
            return MediaHelper::url($this->image_path);
        }

        if ($this->featuredAsset !== null) {
            return $preferPreview ? $this->featuredAsset->url(true) : $this->featuredAsset->sourceUrl();
        }

        $firstGallery = is_array($this->gallery_paths) ? ($this->gallery_paths[0] ?? null) : null;

        return is_string($firstGallery) ? MediaHelper::url($firstGallery) : null;
    }

    /**
     * @return array<int, string>
     */
    public function galleryUrls(bool $preferPreview = false): array
    {
        $urls = [];

        if ($this->imageAsset !== null) {
            $urls[] = $preferPreview ? $this->imageAsset->url(true) : $this->imageAsset->sourceUrl();
        }

        if ($this->image_path !== null && $this->image_path !== '') {
            $primary = MediaHelper::url($this->image_path);
            if ($primary !== null) {
                $urls[] = $primary;
            }
        }

        if (is_array($this->gallery_paths)) {
            foreach ($this->gallery_paths as $path) {
                $url = MediaHelper::url($path);
                if ($url !== null) {
                    $urls[] = $url;
                }
            }
        }

        foreach ($this->assets as $asset) {
            $urls[] = $preferPreview ? $asset->url(true) : $asset->sourceUrl();
        }

        if ($urls === [] && $this->featuredAsset !== null) {
            $urls[] = $preferPreview ? $this->featuredAsset->url(true) : $this->featuredAsset->sourceUrl();
        }

        return array_values(array_unique($urls));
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
     * Product-level size guide override (null falls back to the collection default).
     *
     * @return BelongsTo<SizeGuide, $this>
     */
    public function sizeGuide(): BelongsTo
    {
        return $this->belongsTo(SizeGuide::class, 'size_guide_id');
    }

    /**
     * @return BelongsToMany<Asset, $this>
     */
    public function assets(): BelongsToMany
    {
        return $this->belongsToMany(Asset::class, 'product_assets')
            ->withPivot('sort_order')
            ->orderByPivot('sort_order');
    }

    /**
     * @return BelongsToMany<Collection, $this>
     */
    public function collections(): BelongsToMany
    {
        return $this->belongsToMany(Collection::class, 'collection_product')
            ->withPivot('sort_order');
    }

    /**
     * @return HasMany<OptionGroup, $this>
     */
    public function optionGroups(): HasMany
    {
        return $this->hasMany(OptionGroup::class);
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * @return HasMany<ProductReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gallery_paths' => 'array',
            'weight' => 'integer',
            'length' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'is_enabled' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }
}
