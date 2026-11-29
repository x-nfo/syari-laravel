<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\MediaHelper;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $code
 * @property string $hex
 * @property array<int, string>|null $colors
 * @property string|null $image_path
 * @property int $sort_order
 */
#[Fillable(['name', 'code', 'hex', 'colors', 'image_path', 'sort_order'])]
class ColorSwatch extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = [
        'hex' => '#261F1D',
        'sort_order' => 0,
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $swatch): void {
            $normalized = self::normalizeColors($swatch->colors, $swatch->hex);
            $swatch->colors = $normalized;
            $swatch->hex = $normalized[0];
        });
    }

    /**
     * Normalize an arbitrary array of hex values (flat array or Filament repeater items)
     * into a clean, non-empty list of valid hex color codes.
     *
     * @return array<int, string>
     */
    public static function normalizeColors(mixed $rawColors, ?string $fallbackHex = '#261F1D'): array
    {
        $extracted = [];

        if (is_array($rawColors)) {
            foreach ($rawColors as $item) {
                $candidate = is_array($item) ? ($item['hex'] ?? null) : $item;
                $sanitized = self::sanitizeHex(is_string($candidate) ? $candidate : null);
                if ($sanitized !== null) {
                    $extracted[] = $sanitized;
                }
            }
        }

        if ($extracted === []) {
            $fallback = self::sanitizeHex($fallbackHex) ?? '#261F1D';
            $extracted[] = $fallback;
        }

        return $extracted;
    }

    public static function sanitizeHex(?string $hex): ?string
    {
        if ($hex === null) {
            return null;
        }

        $trimmed = strtoupper(trim($hex));

        if ($trimmed === '') {
            return null;
        }

        if (! str_starts_with($trimmed, '#')) {
            $trimmed = '#'.$trimmed;
        }

        if (preg_match('/^#[0-9A-F]{3}([0-9A-F]{3})?([0-9A-F]{2})?$/', $trimmed) !== 1) {
            return null;
        }

        return $trimmed;
    }

    /**
     * Build a CSS `background` value for 1 (solid), 2 (diagonal 50/50 split), or 3+ (conic pie) colors.
     *
     * @param  array<int, string>  $colors
     */
    public static function buildCssBackground(array $colors): string
    {
        $clean = self::normalizeColors($colors);
        $count = count($clean);

        if ($count === 1) {
            return $clean[0];
        }

        if ($count === 2) {
            return "linear-gradient(135deg, {$clean[0]} 0%, {$clean[0]} 50%, {$clean[1]} 50%, {$clean[1]} 100%)";
        }

        $stops = [];
        $step = 360 / $count;
        foreach ($clean as $index => $hex) {
            $start = round($index * $step, 2);
            $end = round(($index + 1) * $step, 2);
            $stops[] = "{$hex} {$start}deg {$end}deg";
        }

        return 'conic-gradient('.implode(', ', $stops).')';
    }

    /**
     * Render a safe circular swatch HTML snippet for Filament Select dropdowns, tables, and live previews.
     *
     * @param  array<int, string>  $colors
     */
    public static function swatchDotHtml(array $colors, ?string $imageUrl = null, int $size = 16): string
    {
        $px = max(10, min(64, $size));

        if ($imageUrl !== null && $imageUrl !== '') {
            $safeUrl = e($imageUrl);

            return "<span style=\"width:{$px}px;height:{$px}px;border-radius:9999px;border:1px solid rgba(0,0,0,0.18);display:inline-block;flex-shrink:0;overflow:hidden;background-size:cover;background-position:center;background-image:url('{$safeUrl}');\"></span>";
        }

        $bg = e(self::buildCssBackground($colors));

        return "<span style=\"width:{$px}px;height:{$px}px;border-radius:9999px;background:{$bg};border:1px solid rgba(0,0,0,0.18);display:inline-block;flex-shrink:0;\"></span>";
    }

    /**
     * @return array<int, string>
     */
    public function resolvedColors(): array
    {
        return self::normalizeColors($this->colors, $this->hex);
    }

    public function cssBackground(): string
    {
        return self::buildCssBackground($this->resolvedColors());
    }

    public function imageUrl(): ?string
    {
        return MediaHelper::url($this->image_path);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'colors' => 'array',
            'sort_order' => 'integer',
        ];
    }
}
