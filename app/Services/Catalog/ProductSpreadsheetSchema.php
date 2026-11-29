<?php

namespace App\Services\Catalog;

class ProductSpreadsheetSchema
{
    public const int MAX_IMPORT_ROWS = 10000;

    public const int MAX_OPTION_DIMENSIONS = 3;

    /**
     * Ordered list of canonical spreadsheet headers (1 row = 1 ProductVariant).
     *
     * @return list<string>
     */
    public static function headers(): array
    {
        return [
            // Product Identity & Bilingual Copy
            'product_slug',
            'name_en',
            'name_id',
            'description_en',
            'description_id',
            'is_enabled',
            'is_featured',
            // Taxonomy & Shipping
            'collections',
            'facets',
            'weight_g',
            'length_cm',
            'width_cm',
            'height_cm',
            // Variant Identity, Pricing & Stock
            'variant_sku',
            'variant_name_en',
            'variant_name_id',
            'price_idr',
            'compare_at_price_idr',
            'stock_on_hand',
            'track_inventory',
            'low_stock_threshold',
            'variant_weight_g',
            'variant_length_cm',
            'variant_width_cm',
            'variant_height_cm',
            'variant_is_enabled',
            // Dynamic Option Dimensions (Color x Size x Gender)
            'option1_name',
            'option1_display_type',
            'option1_value',
            'option2_name',
            'option2_display_type',
            'option2_value',
            'option3_name',
            'option3_display_type',
            'option3_value',
            // Media
            'image_path',
            'gallery_paths',
            'variant_image_path',
        ];
    }

    /**
     * Minimum required column headers for an import file to be accepted.
     *
     * @return list<string>
     */
    public static function requiredHeaders(): array
    {
        return [
            'product_slug',
            'variant_sku',
            'price_idr',
        ];
    }

    /**
     * Allowed option group display types.
     *
     * @return list<string>
     */
    public static function validDisplayTypes(): array
    {
        return ['pill', 'color_swatch', 'variant_image'];
    }

    /**
     * Neutralize Excel / Calc formula injection payloads on exported string cells.
     */
    public static function sanitizeExportCell(bool|float|int|string|null $value): bool|float|int|string|null
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        $firstChar = $value[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * Strip leading single-quote escape that may have been added during export when re-importing.
     */
    public static function normalizeImportedString(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $trimmed = trim($value);
        if (strlen($trimmed) >= 2 && $trimmed[0] === "'" && in_array($trimmed[1], ['=', '+', '-', '@'], true)) {
            return substr($trimmed, 1);
        }

        return $trimmed;
    }

    /**
     * Parse Indonesian/English friendly boolean values.
     * Returns null when empty so caller can apply defaults; throws nothing.
     *
     * @return array{valid: bool, value: bool|null}
     */
    public static function parseBoolean(string $raw): array
    {
        $normalized = strtolower(trim($raw));
        if ($normalized === '') {
            return ['valid' => true, 'value' => null];
        }

        if (in_array($normalized, ['1', 'true', 'yes', 'y', 'ya', 'aktif', 'on'], true)) {
            return ['valid' => true, 'value' => true];
        }

        if (in_array($normalized, ['0', 'false', 'no', 'n', 'tidak', 'nonaktif', 'off'], true)) {
            return ['valid' => true, 'value' => false];
        }

        return ['valid' => false, 'value' => null];
    }

    /**
     * Parse non-negative integer (IDR price, stock, grams, cm), accepting formatted Rp/thousand separators.
     *
     * @return array{valid: bool, value: int|null}
     */
    public static function parseNonNegativeInt(string $raw, bool $allowCurrencyFormat = false): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return ['valid' => true, 'value' => null];
        }

        $candidate = $trimmed;
        if ($allowCurrencyFormat) {
            // Strip "Rp", spaces, and thousand separators (e.g. "Rp 250.000" or "250,000")
            $candidate = preg_replace('/^rp\.?\s*/i', '', $candidate) ?? $candidate;
            $candidate = str_replace([' ', '_', '.', ','], '', $candidate);
        }

        if (preg_match('/^\d+$/', $candidate) !== 1) {
            return ['valid' => false, 'value' => null];
        }

        return ['valid' => true, 'value' => (int) $candidate];
    }

    /**
     * Split a pipe-delimited list into clean non-empty unique tokens.
     *
     * @return list<string>
     */
    public static function parsePipeList(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }

        $items = [];
        foreach (explode('|', $trimmed) as $part) {
            $clean = trim($part);
            if ($clean !== '') {
                $items[] = $clean;
            }
        }

        return array_values(array_unique($items));
    }

    /**
     * Validate that an imported media path is safe (relative catalog path or trusted internal media URL).
     */
    public static function isSafeMediaPath(string $path): bool
    {
        $clean = trim($path);
        if ($clean === '') {
            return true;
        }

        // Block path traversal and null bytes
        if (str_contains($clean, '..') || str_contains($clean, "\0") || str_contains($clean, '\\')) {
            return false;
        }

        // Allow internal/trusted HTTP(S) URLs only (anti-SSRF)
        if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://')) {
            $host = strtolower((string) parse_url($clean, PHP_URL_HOST));
            if ($host === '') {
                return false;
            }

            $allowedHosts = array_filter([
                strtolower((string) parse_url((string) config('filesystems.disks.r2.url', 'https://media.karimasyari.com'), PHP_URL_HOST)),
                strtolower((string) parse_url((string) config('app.url', 'http://localhost'), PHP_URL_HOST)),
            ]);

            return in_array($host, $allowedHosts, true);
        }

        // Block schemes like javascript:, data:, file:, phar:
        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $clean) === 1) {
            return false;
        }

        // Standard relative storage path (e.g. products/abaya-medina.jpg)
        return preg_match('/^[a-zA-Z0-9\/._\-]+$/', $clean) === 1;
    }

    /**
     * Convert RichEditor HTML description into clean, Excel-friendly plain text without HTML tags.
     */
    public static function htmlToPlainText(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $text = preg_replace('/<br\s*\/?>/i', "\n", $html) ?? $html;
        $text = preg_replace('/<li[^>]*>/i', '- ', $text) ?? $text;
        $text = preg_replace('/<\/li>/i', "\n", $text) ?? $text;
        $text = preg_replace('/<\/(p|div|h[1-6]|ul|ol|blockquote)>/i', "\n\n", $text) ?? $text;

        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\xC2\xA0", ' ', $text);
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        $lines = array_map(
            static fn (string $line): string => trim($line),
            explode("\n", $text),
        );
        $text = implode("\n", $lines);
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Normalize an imported description: preserve HTML if already formatted,
     * or convert plain text paragraphs & "- " bullet lines into clean RichEditor HTML.
     */
    public static function normalizeImportedDescription(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        // Preserve existing HTML markup as-is
        if (preg_match('/<\s*[a-z][a-z0-9]*(?:\s[^>]*)?>/i', $trimmed) === 1) {
            return $trimmed;
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $trimmed);
        $blocks = preg_split("/\n{2,}/", $normalized) ?: [$normalized];
        $htmlParts = [];

        foreach ($blocks as $block) {
            $lines = array_values(array_filter(
                array_map(static fn (string $l): string => trim($l), explode("\n", $block)),
                static fn (string $l): bool => $l !== '',
            ));

            if ($lines === []) {
                continue;
            }

            $allBullets = true;
            foreach ($lines as $line) {
                if (! str_starts_with($line, '- ') && ! str_starts_with($line, '• ')) {
                    $allBullets = false;
                    break;
                }
            }

            if ($allBullets) {
                $items = array_map(static function (string $line): string {
                    $itemText = preg_replace('/^(?:-|•)\s+/u', '', $line) ?? $line;

                    return '<li>'.e($itemText).'</li>';
                }, $lines);

                $htmlParts[] = '<ul>'.implode('', $items).'</ul>';
            } else {
                $escapedLines = array_map(static fn (string $l): string => e($l), $lines);
                $htmlParts[] = '<p>'.implode('<br>', $escapedLines).'</p>';
            }
        }

        return implode('', $htmlParts);
    }

    /**
     * Sample rows for the downloadable multi-sheet Excel template.
     *
     * @return list<list<bool|float|int|string|null>>
     */
    public static function templateExampleRows(): array
    {
        return [
            [
                'khimar-safa-instan',
                'Safa Instant Khimar',
                'Khimar Instan Safa',
                '<p>Lightweight breathable instant khimar for daily modest wear.</p>',
                '<p>Khimar instan ringan dan adem untuk pemakaian harian.</p>',
                1,
                0,
                '',
                '',
                250,
                25,
                20,
                5,
                'KHIMAR-SAFA-ALLSIZE',
                'All Size',
                'All Size',
                185000,
                220000,
                25,
                1,
                5,
                0,
                '',
                '',
                '',
                1,
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
            ],
            [
                'abaya-medina-silk',
                'Medina Silk Abaya',
                'Abaya Sutra Medina',
                '<p>Flowy premium silk abaya with matching pashmina.</p>',
                '<p>Abaya sutra premium jatuh dan elegan lengkap dengan pashmina.</p>',
                1,
                1,
                '',
                '',
                450,
                32,
                24,
                6,
                'ABAYA-MEDINA-BLK-M',
                'Black / M',
                'Hitam / M',
                485000,
                550000,
                15,
                1,
                5,
                450,
                '',
                '',
                '',
                1,
                'Color',
                'color_swatch',
                'Black',
                'Size',
                'pill',
                'M',
                '',
                '',
                '',
                '',
                '',
                '',
            ],
            [
                'abaya-medina-silk',
                'Medina Silk Abaya',
                'Abaya Sutra Medina',
                '<p>Flowy premium silk abaya with matching pashmina.</p>',
                '<p>Abaya sutra premium jatuh dan elegan lengkap dengan pashmina.</p>',
                1,
                1,
                '',
                '',
                450,
                32,
                24,
                6,
                'ABAYA-MEDINA-BLK-L',
                'Black / L',
                'Hitam / L',
                495000,
                550000,
                12,
                1,
                5,
                470,
                '',
                '',
                '',
                1,
                'Color',
                'color_swatch',
                'Black',
                'Size',
                'pill',
                'L',
                '',
                '',
                '',
                '',
                '',
                '',
            ],
        ];
    }

    /**
     * Documentation rows for the "Petunjuk" sheet in the Excel template.
     *
     * @return list<list<string>>
     */
    public static function templateInstructionRows(): array
    {
        return [
            ['Kolom / Topik', 'Aturan & Penjelasan'],
            ['Struktur Baris', '1 baris = 1 Varian Produk (ProductVariant). Produk dengan beberapa warna/ukuran ditulis dalam beberapa baris dengan product_slug yang sama.'],
            ['product_slug (WAJIB)', 'Identifier unik produk (huruf kecil & tanda hubung, mis. abaya-medina-silk). Digunakan sebagai kunci upsert produk.'],
            ['name_en / name_id', 'Minimal salah satu wajib diisi. Jika name_id kosong, otomatis menyalin name_en (dan sebaliknya).'],
            ['variant_sku (WAJIB)', 'Kode SKU unik global per varian (mis. ABAYA-MEDINA-BLK-M). Tidak boleh duplikat dalam file maupun dimiliki produk lain.'],
            ['price_idr (WAJIB)', 'Harga jual dalam Rupiah (angka bulat >= 0, mis. 485000).'],
            ['compare_at_price_idr', 'Harga coret / harga normal (opsional). Harus lebih besar dari price_idr; jika <= price_idr akan otomatis dikosongkan.'],
            ['stock_on_hand', 'Jumlah stok awal/target (angka >= 0). Untuk varian existing, stok hanya diubah sesuai Kebijakan Stok yang dipilih saat import.'],
            ['track_inventory / is_enabled / is_featured', 'Nilai boolean: 1 / 0, true / false, ya / tidak, aktif / nonaktif.'],
            ['collections', 'Slug koleksi dipisahkan pipe (|), contoh: abaya|new-arrivals. Lihat sheet Referensi untuk daftar slug valid.'],
            ['facets', 'Format facet_code:value_code dipisahkan pipe (|), contoh: material:silk|occasion:formal.'],
            ['option1..3_display_type', 'Nilai yang diizinkan: pill (tombol teks), color_swatch (lingkaran warna), variant_image (thumbnail varian).'],
            ['ColorSwatch Otomatis', 'Jika display_type = color_swatch atau variant_image, nama nilai warna akan dicocokkan otomatis dengan master Color Swatch (sheet Referensi).'],
            ['image_path / gallery_paths', 'Path relatif di storage katalog (mis. products/abaya.jpg) atau URL media internal Karima. Pisahkan gallery_paths dengan pipe (|).'],
            ['Non-Destructive Import', 'Import tidak menghapus varian atau produk lain yang tidak tercantum dalam file, sehingga aman untuk import sebagian katalog.'],
        ];
    }
}
