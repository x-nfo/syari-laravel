<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\MediaHelper;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property int|null $parent_id
 * @property string $slug
 * @property array<string, string> $name
 * @property array<string, string>|null $description
 * @property int|null $featured_asset_id
 * @property string|null $image_path
 * @property int $sort_order
 * @property bool $is_active
 * @property int|null $default_size_guide_id
 */
#[Fillable([
    'vendure_id',
    'parent_id',
    'slug',
    'name',
    'description',
    'featured_asset_id',
    'image_path',
    'sort_order',
    'is_active',
    'default_size_guide_id',
])]
class Collection extends Model
{
    use Auditable, HasTranslations;

    /** @var array<int, string> */
    public array $translatable = ['name', 'description'];

    public function imageUrl(bool $preferPreview = false): ?string
    {
        if ($this->featuredAsset !== null) {
            return $preferPreview ? $this->featuredAsset->url(true) : $this->featuredAsset->sourceUrl();
        }

        if ($this->image_path !== null && $this->image_path !== '') {
            return MediaHelper::url($this->image_path);
        }

        return null;
    }

    /**
     * @return BelongsTo<Collection, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Collection, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function featuredAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'featured_asset_id');
    }

    /**
     * Category-level default size guide inherited by products without an override.
     *
     * @return BelongsTo<SizeGuide, $this>
     */
    public function defaultSizeGuide(): BelongsTo
    {
        return $this->belongsTo(SizeGuide::class, 'default_size_guide_id');
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'collection_product')
            ->withPivot('sort_order')
            ->orderByPivot('sort_order');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
