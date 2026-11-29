<?php

namespace App\Services\Catalog;

use App\Data\Catalog\ProductImportOptions;
use App\Data\Catalog\ProductImportRowData;
use App\Data\Catalog\ProductImportValidationResult;
use App\Enums\ProductImportMode;
use App\Models\Collection;
use App\Models\FacetValue;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Str;
use Throwable;

class ProductImportValidator
{
    public function __construct(
        private readonly SpreadsheetReader $reader,
    ) {}

    public function validateFile(
        string $absolutePath,
        ?string $format = null,
        ?ProductImportOptions $options = null,
    ): ProductImportValidationResult {
        $opts = $options ?? new ProductImportOptions;
        $resolvedFormat = $format ?? $this->reader->detectFormat($absolutePath);

        try {
            $headers = $this->reader->readHeaders($absolutePath, $resolvedFormat);
        } catch (Throwable $e) {
            return $this->fatalResult(["File tidak dapat dibaca: {$e->getMessage()}"]);
        }

        if ($headers === []) {
            return $this->fatalResult(['File kosong atau tidak memiliki baris header.']);
        }

        $missingHeaders = array_values(array_diff(ProductSpreadsheetSchema::requiredHeaders(), $headers));
        if ($missingHeaders !== []) {
            return $this->fatalResult([
                'Kolom wajib tidak ditemukan: '.implode(', ', $missingHeaders).'. Gunakan template resmi Karima.',
            ]);
        }

        $headerSet = array_fill_keys($headers, true);

        // Pre-load master & existing lookup maps once (eliminates N+1 queries)
        /** @var array<string, int> $collectionsBySlug */
        $collectionsBySlug = Collection::query()->pluck('id', 'slug')->map(static fn ($id): int => (int) $id)->all();

        /** @var array<string, int> $facetsByPair */
        $facetsByPair = [];
        foreach (FacetValue::query()->with('facet')->get() as $fv) {
            $facetCode = $fv->facet?->code;
            if ($facetCode !== null && $facetCode !== '') {
                $facetsByPair["{$facetCode}:{$fv->code}"] = $fv->id;
            }
        }

        /** @var array<string, array{id: int, deleted: bool}> $existingProducts */
        $existingProducts = [];
        foreach (Product::withTrashed()->get(['id', 'slug', 'deleted_at']) as $prod) {
            $existingProducts[$prod->slug] = [
                'id' => $prod->id,
                'deleted' => $prod->trashed(),
            ];
        }

        /** @var array<string, array{id: int, product_id: int, deleted: bool}> $existingVariants */
        $existingVariants = [];
        foreach (ProductVariant::withTrashed()->get(['id', 'product_id', 'sku', 'deleted_at']) as $var) {
            $existingVariants[$var->sku] = [
                'id' => $var->id,
                'product_id' => $var->product_id,
                'deleted' => $var->trashed(),
            ];
        }

        $rowErrors = [];
        $warnings = [];
        /** @var array<string, list<ProductImportRowData>> $parsedBySlug */
        $parsedBySlug = [];
        /** @var array<string, list<array{row_number: int, values: array<string, string>, errors: list<string>}>> $rawBySlug */
        $rawBySlug = [];
        /** @var list<array{row_number: int, values: array<string, string>, errors: list<string>}> $unmappedFailedRows */
        $unmappedFailedRows = [];
        /** @var array<string, int> $seenSkus */
        $seenSkus = [];

        $totalRows = 0;

        try {
            foreach ($this->reader->iterateRows($absolutePath, $resolvedFormat) as $entry) {
                $totalRows++;

                if ($totalRows > ProductSpreadsheetSchema::MAX_IMPORT_ROWS) {
                    return $this->fatalResult([
                        'Jumlah baris melebihi batas maksimum '.number_format(ProductSpreadsheetSchema::MAX_IMPORT_ROWS).' baris per upload. Pecah file menjadi beberapa bagian.',
                    ]);
                }

                $rowNumber = $entry['row_number'];
                $raw = $entry['values'];
                $errorsForRow = [];

                $rawSlug = trim($raw['product_slug'] ?? '');
                $slug = Str::slug($rawSlug);
                $sku = trim($raw['variant_sku'] ?? '');

                if ($slug === '') {
                    $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $rawSlug, $sku, 'product_slug', 'Kolom product_slug wajib diisi.');
                }

                if ($sku === '') {
                    $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'variant_sku', 'Kolom variant_sku wajib diisi.');
                } elseif (isset($seenSkus[$sku])) {
                    $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'variant_sku', "Duplikat variant_sku '{$sku}' dalam file (sudah muncul di baris {$seenSkus[$sku]}).");
                } else {
                    $seenSkus[$sku] = $rowNumber;
                }

                // Price & compare_at_price
                $priceParsed = ProductSpreadsheetSchema::parseNonNegativeInt($raw['price_idr'] ?? '', allowCurrencyFormat: true);
                if (! $priceParsed['valid'] || $priceParsed['value'] === null) {
                    $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'price_idr', 'Harga (price_idr) wajib berupa angka bulat >= 0.');
                }
                $priceIdr = $priceParsed['value'] ?? 0;

                $compareParsed = ProductSpreadsheetSchema::parseNonNegativeInt($raw['compare_at_price_idr'] ?? '', allowCurrencyFormat: true);
                $compareAtPriceIdr = null;
                if (! $compareParsed['valid']) {
                    $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'compare_at_price_idr', 'Harga coret (compare_at_price_idr) harus berupa angka bulat >= 0.');
                } elseif ($compareParsed['value'] !== null) {
                    if ($compareParsed['value'] <= $priceIdr) {
                        $warnings[] = [
                            'row' => $rowNumber,
                            'slug' => $slug,
                            'sku' => $sku,
                            'message' => "compare_at_price_idr ({$compareParsed['value']}) <= price_idr ({$priceIdr}), akan dikosongkan otomatis.",
                        ];
                    } else {
                        $compareAtPriceIdr = $compareParsed['value'];
                    }
                }

                // Integer columns
                $stockParsed = $this->validateOptionalInt($raw, 'stock_on_hand', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);
                $lowStockParsed = $this->validateOptionalInt($raw, 'low_stock_threshold', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);
                $weightG = $this->validateOptionalInt($raw, 'weight_g', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);
                $lengthCm = $this->validateOptionalInt($raw, 'length_cm', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);
                $widthCm = $this->validateOptionalInt($raw, 'width_cm', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);
                $heightCm = $this->validateOptionalInt($raw, 'height_cm', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);
                $variantWeightG = $this->validateOptionalInt($raw, 'variant_weight_g', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);
                $variantLengthCm = $this->validateOptionalInt($raw, 'variant_length_cm', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);
                $variantWidthCm = $this->validateOptionalInt($raw, 'variant_width_cm', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);
                $variantHeightCm = $this->validateOptionalInt($raw, 'variant_height_cm', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);

                // Boolean columns
                $isEnabled = $this->validateOptionalBool($raw, 'is_enabled', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);
                $isFeatured = $this->validateOptionalBool($raw, 'is_featured', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);
                $trackInventory = $this->validateOptionalBool($raw, 'track_inventory', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);
                $variantIsEnabled = $this->validateOptionalBool($raw, 'variant_is_enabled', $rowNumber, $slug, $sku, $rowErrors, $errorsForRow);

                // Collections (reject unknown slugs)
                $collectionSlugs = ProductSpreadsheetSchema::parsePipeList($raw['collections'] ?? '');
                foreach ($collectionSlugs as $colSlug) {
                    if (! isset($collectionsBySlug[$colSlug])) {
                        $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'collections', "Slug koleksi '{$colSlug}' tidak ditemukan di database.");
                    }
                }

                // Facets (reject unknown facet:value pairs)
                $facetPairs = ProductSpreadsheetSchema::parsePipeList($raw['facets'] ?? '');
                foreach ($facetPairs as $pair) {
                    if (! isset($facetsByPair[$pair])) {
                        $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'facets', "Facet '{$pair}' tidak ditemukan di database (format: facet_code:value_code).");
                    }
                }

                // Option dimensions (1..3)
                $optionsList = [];
                $seenOptionGroupCodes = [];
                for ($slot = 1; $slot <= ProductSpreadsheetSchema::MAX_OPTION_DIMENSIONS; $slot++) {
                    $optName = trim($raw["option{$slot}_name"] ?? '');
                    $optType = strtolower(trim($raw["option{$slot}_display_type"] ?? ''));
                    $optVal = trim($raw["option{$slot}_value"] ?? '');

                    if ($optName === '' && $optVal === '') {
                        continue;
                    }

                    if ($optName === '' || $optVal === '') {
                        $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, "option{$slot}_name", "option{$slot}_name dan option{$slot}_value harus diisi berpasangan.");

                        continue;
                    }

                    $resolvedType = $optType !== '' ? $optType : 'pill';
                    if (! in_array($resolvedType, ProductSpreadsheetSchema::validDisplayTypes(), true)) {
                        $this->pushRowError(
                            $rowErrors,
                            $errorsForRow,
                            $rowNumber,
                            $slug,
                            $sku,
                            "option{$slot}_display_type",
                            "display_type '{$resolvedType}' tidak valid (pilih: pill, color_swatch, variant_image).",
                        );

                        continue;
                    }

                    $groupCode = Str::slug($optName);
                    $valCode = Str::slug($optVal);

                    if ($groupCode === '' || $valCode === '') {
                        $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, "option{$slot}_name", "Nama atau nilai opsi {$slot} tidak valid.");

                        continue;
                    }

                    if (isset($seenOptionGroupCodes[$groupCode])) {
                        $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, "option{$slot}_name", "Dimensi opsi '{$optName}' duplikat dalam baris yang sama.");

                        continue;
                    }
                    $seenOptionGroupCodes[$groupCode] = true;

                    $optionsList[] = [
                        'name' => $optName,
                        'code' => $groupCode,
                        'display_type' => $resolvedType,
                        'value' => $optVal,
                        'value_code' => $valCode,
                    ];
                }

                // Media path safety (anti-SSRF & path traversal)
                $imagePath = trim($raw['image_path'] ?? '');
                if ($imagePath !== '' && ! ProductSpreadsheetSchema::isSafeMediaPath($imagePath)) {
                    $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'image_path', 'Path/URL image_path tidak diizinkan (hanya path relatif storage atau URL media internal).');
                }

                $galleryPaths = ProductSpreadsheetSchema::parsePipeList($raw['gallery_paths'] ?? '');
                foreach ($galleryPaths as $gPath) {
                    if (! ProductSpreadsheetSchema::isSafeMediaPath($gPath)) {
                        $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'gallery_paths', "Path/URL galeri '{$gPath}' tidak diizinkan.");
                        break;
                    }
                }

                $variantImagePath = trim($raw['variant_image_path'] ?? '');
                if ($variantImagePath !== '' && ! ProductSpreadsheetSchema::isSafeMediaPath($variantImagePath)) {
                    $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'variant_image_path', 'Path/URL variant_image_path tidak diizinkan.');
                }

                // Mode, Soft-Delete & Cross-Product SKU Conflict checks
                $existingProduct = $slug !== '' ? ($existingProducts[$slug] ?? null) : null;
                $existingVariant = $sku !== '' ? ($existingVariants[$sku] ?? null) : null;

                if ($existingProduct !== null && $existingProduct['deleted'] && ! $opts->restoreTrashed) {
                    $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'product_slug', "Produk '{$slug}' berada di Trash. Centang opsi pulihkan dari Trash atau gunakan slug lain.");
                }

                if ($existingVariant !== null && $existingVariant['deleted'] && ! $opts->restoreTrashed) {
                    $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'variant_sku', "SKU '{$sku}' berada di Trash. Centang opsi pulihkan dari Trash atau gunakan SKU lain.");
                }

                if ($existingVariant !== null) {
                    if ($existingProduct === null || $existingVariant['product_id'] !== $existingProduct['id']) {
                        $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'variant_sku', "SKU '{$sku}' sudah terdaftar pada produk lain di database.");
                    }
                }

                if ($opts->mode === ProductImportMode::CreateOnly) {
                    if ($existingProduct !== null) {
                        $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'product_slug', "Mode Tambah Baru: produk '{$slug}' sudah ada.");
                    }
                    if ($existingVariant !== null) {
                        $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'variant_sku', "Mode Tambah Baru: SKU '{$sku}' sudah ada.");
                    }
                } elseif ($opts->mode === ProductImportMode::UpdateOnly) {
                    if ($existingProduct === null) {
                        $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'product_slug', "Mode Perbarui Saja: produk '{$slug}' tidak ditemukan.");
                    }
                    if ($existingVariant === null) {
                        $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, 'variant_sku', "Mode Perbarui Saja: SKU '{$sku}' tidak ditemukan.");
                    }
                }

                if ($slug === '') {
                    $unmappedFailedRows[] = [
                        'row_number' => $rowNumber,
                        'values' => $raw,
                        'errors' => $errorsForRow,
                    ];

                    continue;
                }

                $rawBySlug[$slug][] = [
                    'row_number' => $rowNumber,
                    'values' => $raw,
                    'errors' => $errorsForRow,
                ];

                if ($errorsForRow === []) {
                    $parsedBySlug[$slug][] = new ProductImportRowData(
                        rowNumber: $rowNumber,
                        rawValues: $raw,
                        productSlug: $slug,
                        nameEn: trim($raw['name_en'] ?? ''),
                        nameId: trim($raw['name_id'] ?? ''),
                        descriptionEn: (string) ($raw['description_en'] ?? ''),
                        descriptionId: (string) ($raw['description_id'] ?? ''),
                        isEnabled: $isEnabled,
                        isFeatured: $isFeatured,
                        collectionSlugs: $collectionSlugs,
                        hasCollectionsColumn: isset($headerSet['collections']),
                        facetPairs: $facetPairs,
                        hasFacetsColumn: isset($headerSet['facets']),
                        weightG: $weightG,
                        lengthCm: $lengthCm,
                        widthCm: $widthCm,
                        heightCm: $heightCm,
                        variantSku: $sku,
                        variantNameEn: trim($raw['variant_name_en'] ?? ''),
                        variantNameId: trim($raw['variant_name_id'] ?? ''),
                        priceIdr: $priceIdr,
                        compareAtPriceIdr: $compareAtPriceIdr,
                        stockOnHand: $stockParsed,
                        trackInventory: $trackInventory,
                        lowStockThreshold: $lowStockParsed,
                        variantWeightG: $variantWeightG,
                        variantLengthCm: $variantLengthCm,
                        variantWidthCm: $variantWidthCm,
                        variantHeightCm: $variantHeightCm,
                        variantIsEnabled: $variantIsEnabled,
                        options: $optionsList,
                        imagePath: $imagePath !== '' ? $imagePath : null,
                        galleryPaths: $galleryPaths,
                        hasGalleryColumn: isset($headerSet['gallery_paths']),
                        variantImagePath: $variantImagePath !== '' ? $variantImagePath : null,
                    );
                }
            }
        } catch (Throwable $e) {
            return $this->fatalResult(["Gagal memparsing isi file: {$e->getMessage()}"]);
        }

        if ($totalRows === 0) {
            return $this->fatalResult(['File tidak memiliki baris data di bawah header.']);
        }

        // Per-product group validation (atomic per product_slug)
        $validGroups = [];
        $failedRows = $unmappedFailedRows;
        $validRowsCount = 0;
        $productsToCreate = 0;
        $productsToUpdate = 0;
        $variantsToCreate = 0;
        $variantsToUpdate = 0;

        foreach ($rawBySlug as $slug => $rawEntries) {
            if ($rawEntries === []) {
                continue;
            }

            $groupHasRowErrors = false;
            foreach ($rawEntries as $re) {
                if ($re['errors'] !== []) {
                    $groupHasRowErrors = true;
                    break;
                }
            }

            $existingProduct = $existingProducts[$slug] ?? null;

            // New products require at least name_en or name_id on one of their rows
            if (! $groupHasRowErrors && $existingProduct === null) {
                $hasName = false;
                foreach ($parsedBySlug[$slug] ?? [] as $rowDto) {
                    if ($rowDto->nameEn !== '' || $rowDto->nameId !== '') {
                        $hasName = true;
                        break;
                    }
                }

                if (! $hasName) {
                    $groupHasRowErrors = true;
                    $firstEntry = $rawEntries[0];
                    $firstRowNum = $firstEntry['row_number'];
                    $firstSku = $firstEntry['values']['variant_sku'] ?? '';
                    $msg = "Produk baru '{$slug}' wajib memiliki minimal name_en atau name_id.";
                    $rowErrors[] = [
                        'row' => $firstRowNum,
                        'slug' => $slug,
                        'sku' => $firstSku,
                        'column' => 'name_en',
                        'message' => $msg,
                    ];
                    $rawEntries[0] = [
                        'row_number' => $firstEntry['row_number'],
                        'values' => $firstEntry['values'],
                        'errors' => [...$firstEntry['errors'], $msg],
                    ];
                }
            }

            if ($groupHasRowErrors) {
                foreach ($rawEntries as $re) {
                    $errs = $re['errors'] !== []
                        ? $re['errors']
                        : ["Dilewati karena baris lain pada produk '{$slug}' memiliki error validasi."];

                    $failedRows[] = [
                        'row_number' => $re['row_number'],
                        'values' => $re['values'],
                        'errors' => $errs,
                    ];
                }

                continue;
            }

            $groupDtos = $parsedBySlug[$slug] ?? [];
            if ($groupDtos === []) {
                continue;
            }

            $validGroups[$slug] = $groupDtos;
            $validRowsCount += count($groupDtos);

            if ($existingProduct === null) {
                $productsToCreate++;
            } else {
                $productsToUpdate++;
            }

            foreach ($groupDtos as $dto) {
                if (isset($existingVariants[$dto->variantSku])) {
                    $variantsToUpdate++;
                } else {
                    $variantsToCreate++;
                }
            }
        }

        usort($failedRows, static fn (array $a, array $b): int => $a['row_number'] <=> $b['row_number']);

        return new ProductImportValidationResult(
            fatalErrors: [],
            rowErrors: $rowErrors,
            warnings: $warnings,
            validGroups: $validGroups,
            failedRows: $failedRows,
            totalRows: $totalRows,
            validRows: $validRowsCount,
            errorRows: count($failedRows),
            productsToCreate: $productsToCreate,
            productsToUpdate: $productsToUpdate,
            variantsToCreate: $variantsToCreate,
            variantsToUpdate: $variantsToUpdate,
        );
    }

    /**
     * @param  list<string>  $fatalErrors
     */
    private function fatalResult(array $fatalErrors): ProductImportValidationResult
    {
        return new ProductImportValidationResult(
            fatalErrors: $fatalErrors,
            rowErrors: [],
            warnings: [],
            validGroups: [],
            failedRows: [],
            totalRows: 0,
            validRows: 0,
            errorRows: 0,
            productsToCreate: 0,
            productsToUpdate: 0,
            variantsToCreate: 0,
            variantsToUpdate: 0,
        );
    }

    /**
     * @param  array<string, string>  $raw
     * @param  list<array{row: int, slug: string, sku: string, column: string, message: string}>  $rowErrors
     * @param  list<string>  $errorsForRow
     */
    private function validateOptionalInt(
        array $raw,
        string $column,
        int $rowNumber,
        string $slug,
        string $sku,
        array &$rowErrors,
        array &$errorsForRow,
    ): ?int {
        $parsed = ProductSpreadsheetSchema::parseNonNegativeInt($raw[$column] ?? '');
        if (! $parsed['valid']) {
            $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, $column, "Kolom {$column} harus berupa angka bulat >= 0.");

            return null;
        }

        return $parsed['value'];
    }

    /**
     * @param  array<string, string>  $raw
     * @param  list<array{row: int, slug: string, sku: string, column: string, message: string}>  $rowErrors
     * @param  list<string>  $errorsForRow
     */
    private function validateOptionalBool(
        array $raw,
        string $column,
        int $rowNumber,
        string $slug,
        string $sku,
        array &$rowErrors,
        array &$errorsForRow,
    ): ?bool {
        $parsed = ProductSpreadsheetSchema::parseBoolean($raw[$column] ?? '');
        if (! $parsed['valid']) {
            $this->pushRowError($rowErrors, $errorsForRow, $rowNumber, $slug, $sku, $column, "Kolom {$column} harus berupa nilai boolean (1/0, true/false, ya/tidak).");

            return null;
        }

        return $parsed['value'];
    }

    /**
     * @param  list<array{row: int, slug: string, sku: string, column: string, message: string}>  $rowErrors
     * @param  list<string>  $errorsForRow
     */
    private function pushRowError(
        array &$rowErrors,
        array &$errorsForRow,
        int $rowNumber,
        string $slug,
        string $sku,
        string $column,
        string $message,
    ): void {
        $rowErrors[] = [
            'row' => $rowNumber,
            'slug' => $slug,
            'sku' => $sku,
            'column' => $column,
            'message' => $message,
        ];
        $errorsForRow[] = "[{$column}] {$message}";
    }
}
