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
 * @property string $image_url
 * @property string|null $title
 * @property string|null $description
 * @property string|null $link_url
 * @property bool $is_active
 * @property int $sort_order
 * @property CarbonImmutable|null $start_date
 * @property CarbonImmutable|null $end_date
 */
#[Fillable([
    'vendure_id',
    'image_url',
    'image_asset_id',
    'title',
    'description',
    'link_url',
    'is_active',
    'sort_order',
    'start_date',
    'end_date',
])]
class PromoBanner extends Model
{
    use Auditable;

    public function resolvedImageUrl(): ?string
    {
        if ($this->imageAsset !== null) {
            return $this->imageAsset->sourceUrl();
        }

        return MediaHelper::url($this->image_url);
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function imageAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'image_asset_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'start_date' => 'datetime',
            'end_date' => 'datetime',
        ];
    }
}
