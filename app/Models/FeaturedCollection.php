<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property int $collection_id
 * @property int $sort_order
 * @property bool $is_active
 */
#[Fillable([
    'vendure_id',
    'collection_id',
    'sort_order',
    'is_active',
])]
class FeaturedCollection extends Model
{
    use Auditable;

    /**
     * Scope to active curated collections whose parent collection is also active,
     * ordered deterministically by sort_order then id.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActiveForStorefront(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereHas('collection', static fn (Builder $collectionQuery): Builder => $collectionQuery->where('is_active', true))
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * @return BelongsTo<Collection, $this>
     */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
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
