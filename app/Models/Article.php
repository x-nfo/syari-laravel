<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\MediaHelper;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property string $slug
 * @property string $title
 * @property string|null $excerpt
 * @property string $body
 * @property string|null $featured_image
 * @property bool $is_published
 * @property CarbonImmutable|null $published_at
 */
#[Fillable([
    'vendure_id',
    'slug',
    'title',
    'excerpt',
    'body',
    'featured_image',
    'featured_image_asset_id',
    'is_published',
    'published_at',
])]
class Article extends Model
{
    use Auditable;

    public function featuredImageUrl(): ?string
    {
        if ($this->featuredImageAsset !== null) {
            return $this->featuredImageAsset->url();
        }

        return MediaHelper::url($this->featured_image);
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function featuredImageAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'featured_image_asset_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }
}
