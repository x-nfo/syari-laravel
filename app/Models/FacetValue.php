<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property int $facet_id
 * @property string $code
 * @property array<string, string> $name
 */
#[Fillable(['vendure_id', 'facet_id', 'code', 'name'])]
class FacetValue extends Model
{
    use HasTranslations;

    /** @var array<int, string> */
    public array $translatable = ['name'];

    /**
     * @return BelongsTo<Facet, $this>
     */
    public function facet(): BelongsTo
    {
        return $this->belongsTo(Facet::class);
    }
}
