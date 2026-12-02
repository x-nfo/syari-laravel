<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Str;

/**
 * Normalizes stored builder blocks into a frontend-safe payload.
 *
 * Stored shape:  ['type' => 'image', 'data' => [...]]
 * Output shape:  ['type' => 'image', 'data' => [...]] with absolute URLs and
 * sanitized rich-text HTML, so neither Inertia nor Blade has to resolve
 * storage paths or trust stored HTML.
 */
final class ContentBlocks
{
    private const WIDTHS = ['normal', 'wide', 'full'];

    private const RATIOS = ['50/50', '60/40', '40/60'];

    private const HEADING_LEVELS = ['h2', 'h3', 'h4'];

    /**
     * @param  array<int, array<string, mixed>>|null  $blocks
     * @return array<int, array{type: string, data: array<string, mixed>}>
     */
    public static function present(?array $blocks): array
    {
        $presented = [];

        foreach ($blocks ?? [] as $block) {
            if (! is_array($block) || ! isset($block['type']) || ! is_string($block['type'])) {
                continue;
            }

            $data = is_array($block['data'] ?? null) ? $block['data'] : [];
            $normalized = match ($block['type']) {
                'heading' => self::heading($data),
                'paragraph' => self::paragraph($data),
                'image' => self::image($data),
                'two_columns' => self::twoColumns($data),
                'callout' => self::callout($data),
                'spacer' => self::spacer($data),
                'product_card' => self::productCard($data),
                default => null,
            };

            if ($normalized === null) {
                continue;
            }

            $presented[] = ['type' => $block['type'], 'data' => $normalized];
        }

        return $presented;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private static function heading(array $data): ?array
    {
        $text = self::string($data['text'] ?? null);

        if ($text === null) {
            return null;
        }

        $level = self::string($data['level'] ?? null) ?? 'h2';

        return [
            'text' => $text,
            'level' => in_array($level, self::HEADING_LEVELS, true) ? $level : 'h2',
            'align' => self::string($data['align'] ?? null) === 'center' ? 'center' : 'left',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private static function paragraph(array $data): ?array
    {
        $html = self::richText($data['content'] ?? null);

        return $html === null ? null : ['html' => $html];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private static function image(array $data): ?array
    {
        $url = MediaHelper::url(self::string($data['path'] ?? null));

        if ($url === null) {
            return null;
        }

        $width = self::string($data['width'] ?? null) ?? 'normal';

        return [
            'url' => $url,
            'alt' => self::string($data['alt'] ?? null) ?? '',
            'caption' => self::string($data['caption'] ?? null),
            'width' => in_array($width, self::WIDTHS, true) ? $width : 'normal',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private static function twoColumns(array $data): ?array
    {
        $left = self::column($data, 'left');
        $right = self::column($data, 'right');

        if ($left === null && $right === null) {
            return null;
        }

        $ratio = self::string($data['ratio'] ?? null) ?? '50/50';

        return [
            'ratio' => in_array($ratio, self::RATIOS, true) ? $ratio : '50/50',
            'left' => $left,
            'right' => $right,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private static function column(array $data, string $key): ?array
    {
        $type = self::string($data["{$key}_type"] ?? null) ?? 'text';

        if ($type === 'image') {
            $url = MediaHelper::url(self::string($data["{$key}_image"] ?? null));

            return $url === null ? null : [
                'type' => 'image',
                'url' => $url,
                'alt' => self::string($data["{$key}_alt"] ?? null) ?? '',
            ];
        }

        $html = self::richText($data["{$key}_content"] ?? null);

        return $html === null ? null : ['type' => 'text', 'html' => $html];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private static function callout(array $data): ?array
    {
        $content = self::string($data['content'] ?? null);

        if ($content === null) {
            return null;
        }

        $variant = self::string($data['variant'] ?? null) ?? 'info';

        return [
            'variant' => in_array($variant, ['info', 'tip', 'quote'], true) ? $variant : 'info',
            'content' => $content,
            'source' => self::string($data['source'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function spacer(array $data): array
    {
        $size = self::string($data['size'] ?? null) ?? 'md';

        return [
            'size' => in_array($size, ['sm', 'md', 'lg'], true) ? $size : 'md',
            'divider' => (bool) ($data['divider'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private static function productCard(array $data): ?array
    {
        $productId = $data['product_id'] ?? null;

        if (! is_numeric($productId)) {
            return null;
        }

        $product = Product::query()
            ->with(['variants' => static fn ($query) => $query->where('is_enabled', true)->orderBy('price')])
            ->where('is_enabled', true)
            ->find((int) $productId);

        if ($product === null) {
            return null;
        }

        /** @var ProductVariant|null $variant */
        $variant = $product->variants->first();
        $locale = app()->getLocale();

        return [
            'id' => $product->id,
            'slug' => $product->slug,
            'name' => (string) $product->getTranslation('name', $locale),
            'image_url' => $product->primaryImageUrl(),
            'price' => $variant?->price,
            'in_stock' => $variant === null ? false : $variant->hasStockFor(1),
            'heading' => self::string($data['heading'] ?? null),
            'cta_label' => self::string($data['cta_label'] ?? null) ?? 'Lihat Produk',
            'locale' => $locale,
        ];
    }

    /**
     * Rich editor HTML is untrusted: it round-trips through the browser.
     */
    private static function richText(mixed $value): ?string
    {
        $html = self::string($value);

        return $html === null ? null : Str::sanitizeHtml($html);
    }

    private static function string(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
