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
 * @property array<int, array<string, mixed>>|null $content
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
    'content',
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
            'content' => 'array',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /**
     * Builder blocks, falling back to the legacy HTML body wrapped as a single
     * paragraph block so old articles keep rendering through the new renderer.
     *
     * @return array<int, array<string, mixed>>
     */
    public function contentBlocks(): array
    {
        $blocks = $this->content;

        if (is_array($blocks) && $blocks !== []) {
            return array_values(array_filter($blocks, static fn (mixed $block): bool => is_array($block) && isset($block['type'])));
        }

        if (trim($this->body) === '') {
            return [];
        }

        return [[
            'type' => 'paragraph',
            'data' => ['content' => $this->body],
        ]];
    }
}
