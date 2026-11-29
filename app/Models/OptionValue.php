<?php

namespace App\Models;

use App\Support\MediaHelper;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property int $option_group_id
 * @property string $code
 * @property array<string, string> $name
 * @property string|null $color_hex
 * @property array<int, string>|null $color_hexes
 * @property string|null $swatch_image_path
 * @property int|null $color_swatch_id
 */
#[Fillable(['vendure_id', 'option_group_id', 'code', 'name', 'color_hex', 'color_hexes', 'swatch_image_path', 'color_swatch_id'])]
class OptionValue extends Model
{
    use HasTranslations;

    /** @var array<int, string> */
    public array $translatable = ['name'];

    /**
     * Resolve all hex colors for this option value (1 for solid, 2+ for multi-tone garments).
     *
     * @return array<int, string>
     */
    public function resolvedColorHexes(): array
    {
        if ($this->colorSwatch !== null) {
            return $this->colorSwatch->resolvedColors();
        }

        if (is_array($this->color_hexes) && $this->color_hexes !== []) {
            return ColorSwatch::normalizeColors($this->color_hexes, $this->color_hex);
        }

        $single = ColorSwatch::sanitizeHex($this->color_hex);

        return $single !== null ? [$single] : [];
    }

    public function resolvedColorHex(): ?string
    {
        $hexes = $this->resolvedColorHexes();

        return $hexes[0] ?? null;
    }

    public function resolvedSwatchImageUrl(): ?string
    {
        if ($this->swatch_image_path !== null && $this->swatch_image_path !== '') {
            return MediaHelper::url($this->swatch_image_path);
        }

        return $this->colorSwatch?->imageUrl();
    }

    /**
     * @return BelongsTo<OptionGroup, $this>
     */
    public function optionGroup(): BelongsTo
    {
        return $this->belongsTo(OptionGroup::class);
    }

    /**
     * @return BelongsTo<ColorSwatch, $this>
     */
    public function colorSwatch(): BelongsTo
    {
        return $this->belongsTo(ColorSwatch::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'color_hexes' => 'array',
        ];
    }
}
