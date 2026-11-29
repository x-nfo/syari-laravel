<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property string $code
 * @property array<string, string> $name
 * @property bool $is_private
 */
#[Fillable(['vendure_id', 'code', 'name', 'is_private'])]
class Facet extends Model
{
    use HasTranslations;

    /** @var array<int, string> */
    public array $translatable = ['name'];

    /**
     * @return HasMany<FacetValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(FacetValue::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
        ];
    }
}
