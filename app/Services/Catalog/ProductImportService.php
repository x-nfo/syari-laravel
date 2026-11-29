<?php

namespace App\Services\Catalog;

use App\Data\Catalog\ProductImportOptions;
use App\Data\Catalog\ProductImportRowData;
use App\Enums\CatalogTransferStatus;
use App\Enums\PermissionName;
use App\Enums\ProductImportStockPolicy;
use App\Enums\StockMovementType;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Models\CatalogTransfer;
use App\Models\Collection;
use App\Models\ColorSwatch;
use App\Models\FacetValue;
use App\Models\OptionGroup;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProductImportService
{
    public const int SYNC_ROW_THRESHOLD = 500;

    public function __construct(
        private readonly ProductImportValidator $validator,
        private readonly SpreadsheetWriter $writer,
        private readonly InventoryService $inventoryService,
    ) {}

    /**
     * Execute a catalog product import for the given CatalogTransfer record.
     *
     * @throws AuthorizationException
     */
    public function runTransfer(CatalogTransfer $transfer): CatalogTransfer
    {
        $actor = $transfer->user;
        $options = ProductImportOptions::fromArray(is_array($transfer->options) ? $transfer->options : []);

        if ($options->stockPolicy->requiresInventoryAdjustPermission()) {
            if ($actor === null || ! $actor->hasPermission(PermissionName::InventoryAdjust)) {
                throw new AuthorizationException('Izin inventory.adjust diperlukan untuk mengubah stok varian existing saat import.');
            }
        }

        $transfer->update([
            'status' => CatalogTransferStatus::Processing,
            'started_at' => now(),
        ]);

        $startedAt = microtime(true);

        if ($transfer->source_path === null || $transfer->source_path === '') {
            $transfer->update([
                'status' => CatalogTransferStatus::Failed,
                'summary' => ['fatal_errors' => ['File sumber import tidak ditemukan.']],
                'finished_at' => now(),
            ]);

            return $transfer->refresh();
        }

        $disk = Storage::disk($transfer->source_disk);
        $absolutePath = $disk->path($transfer->source_path);

        if (! is_file($absolutePath)) {
            $transfer->update([
                'status' => CatalogTransferStatus::Failed,
                'summary' => ['fatal_errors' => ['File sumber import tidak ditemukan di storage.']],
                'finished_at' => now(),
            ]);

            return $transfer->refresh();
        }

        $validation = $this->validator->validateFile($absolutePath, $transfer->format, $options);

        if ($validation->hasFatalErrors()) {
            $transfer->update([
                'status' => CatalogTransferStatus::Failed,
                'total_rows' => $validation->totalRows,
                'failed_rows' => $validation->errorRows,
                'summary' => $validation->toSummaryArray(),
                'finished_at' => now(),
            ]);

            return $transfer->refresh();
        }

        // Pre-load lookup maps once for fast transactional upserts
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

        /** @var array<string, ColorSwatch> $swatchesByCode */
        $swatchesByCode = ColorSwatch::query()->get()->keyBy('code')->all();

        $productsCreated = 0;
        $productsUpdated = 0;
        $variantsCreated = 0;
        $variantsUpdated = 0;
        $processedRows = 0;
        $failedRows = $validation->failedRows;

        foreach ($validation->validGroups as $slug => $rows) {
            try {
                $groupResult = $this->importProductGroup(
                    slug: $slug,
                    rows: $rows,
                    options: $options,
                    transfer: $transfer,
                    actor: $actor,
                    collectionsBySlug: $collectionsBySlug,
                    facetsByPair: $facetsByPair,
                    swatchesByCode: $swatchesByCode,
                );

                if ($groupResult['product_created']) {
                    $productsCreated++;
                } else {
                    $productsUpdated++;
                }

                $variantsCreated += $groupResult['variants_created'];
                $variantsUpdated += $groupResult['variants_updated'];
                $processedRows += count($rows);
            } catch (Throwable $e) {
                foreach ($rows as $rowDto) {
                    $failedRows[] = [
                        'row_number' => $rowDto->rowNumber,
                        'values' => $rowDto->rawValues,
                        'errors' => ["Error runtime saat menyimpan produk '{$slug}': {$e->getMessage()}"],
                    ];
                }
            }
        }

        $errorReportPath = null;
        if ($failedRows !== []) {
            usort($failedRows, static fn (array $a, array $b): int => $a['row_number'] <=> $b['row_number']);
            $errorReportPath = $this->writeErrorReport($transfer, $failedRows);
        }

        $failedCount = count($failedRows);
        $status = match (true) {
            $processedRows === 0 && $failedCount > 0 => CatalogTransferStatus::Failed,
            $failedCount > 0 => CatalogTransferStatus::CompletedWithErrors,
            default => CatalogTransferStatus::Completed,
        };

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        $transfer->update([
            'status' => $status,
            'error_report_path' => $errorReportPath,
            'total_rows' => $validation->totalRows,
            'processed_rows' => $processedRows,
            'products_created' => $productsCreated,
            'products_updated' => $productsUpdated,
            'variants_created' => $variantsCreated,
            'variants_updated' => $variantsUpdated,
            'failed_rows' => $failedCount,
            'summary' => [
                ...$validation->toSummaryArray(),
                'duration_ms' => $durationMs,
            ],
            'finished_at' => now(),
            'expires_at' => now()->addDays(7),
        ]);

        activity('catalog')
            ->performedOn($transfer)
            ->causedBy($actor)
            ->withProperties([
                'transfer_ulid' => $transfer->ulid,
                'mode' => $options->mode->value,
                'stock_policy' => $options->stockPolicy->value,
                'products_created' => $productsCreated,
                'products_updated' => $productsUpdated,
                'variants_created' => $variantsCreated,
                'variants_updated' => $variantsUpdated,
                'failed_rows' => $failedCount,
                'duration_ms' => $durationMs,
            ])
            ->log('Menjalankan import katalog produk');

        return $transfer->refresh();
    }

    /**
     * Atomically upsert a single Product along with its OptionGroups, OptionValues, and ProductVariants.
     *
     * @param  list<ProductImportRowData>  $rows
     * @param  array<string, int>  $collectionsBySlug
     * @param  array<string, int>  $facetsByPair
     * @param  array<string, ColorSwatch>  $swatchesByCode
     * @return array{product_created: bool, variants_created: int, variants_updated: int}
     */
    private function importProductGroup(
        string $slug,
        array $rows,
        ProductImportOptions $options,
        CatalogTransfer $transfer,
        ?User $actor,
        array $collectionsBySlug,
        array $facetsByPair,
        array $swatchesByCode,
    ): array {
        return DB::transaction(function () use (
            $slug,
            $rows,
            $options,
            $transfer,
            $actor,
            $collectionsBySlug,
            $facetsByPair,
            $swatchesByCode,
        ): array {
            $primary = $rows[0];
            $existingProduct = Product::withTrashed()->where('slug', $slug)->first();
            $productCreated = $existingProduct === null;

            if ($existingProduct !== null && $existingProduct->trashed()) {
                if (! $options->restoreTrashed) {
                    throw new RuntimeException("Produk '{$slug}' berada di Trash.");
                }
                $existingProduct->restore();
            }

            // Pick first non-empty product-level text across the group
            $nameEn = $this->firstNonEmpty($rows, static fn (ProductImportRowData $r): string => $r->nameEn);
            $nameId = $this->firstNonEmpty($rows, static fn (ProductImportRowData $r): string => $r->nameId);
            $rawDescEn = $this->firstNonEmpty($rows, static fn (ProductImportRowData $r): string => $r->descriptionEn);
            $rawDescId = $this->firstNonEmpty($rows, static fn (ProductImportRowData $r): string => $r->descriptionId);
            $descEn = $rawDescEn !== '' ? ProductSpreadsheetSchema::normalizeImportedDescription($rawDescEn) : '';
            $descId = $rawDescId !== '' ? ProductSpreadsheetSchema::normalizeImportedDescription($rawDescId) : '';

            if ($existingProduct !== null) {
                $currentNameEn = (string) $existingProduct->getTranslation('name', 'en', false);
                $currentNameId = (string) $existingProduct->getTranslation('name', 'id', false);
                $currentDescEn = (string) $existingProduct->getTranslation('description', 'en', false);
                $currentDescId = (string) $existingProduct->getTranslation('description', 'id', false);

                $localeData = CreateProduct::ensureLocaleFallbacks([
                    'name' => [
                        'en' => $nameEn !== '' ? $nameEn : $currentNameEn,
                        'id' => $nameId !== '' ? $nameId : ($nameEn !== '' && $currentNameId === '' ? $nameEn : $currentNameId),
                    ],
                    'description' => [
                        'en' => $descEn !== '' ? $descEn : $currentDescEn,
                        'id' => $descId !== '' ? $descId : ($descEn !== '' && $currentDescId === '' ? $descEn : $currentDescId),
                    ],
                ]);

                $productPayload = [
                    'name' => $localeData['name'],
                    'description' => $localeData['description'],
                ];

                if ($primary->isEnabled !== null) {
                    $productPayload['is_enabled'] = $primary->isEnabled;
                }
                if ($primary->isFeatured !== null) {
                    $productPayload['is_featured'] = $primary->isFeatured;
                }
                if ($primary->weightG !== null) {
                    $productPayload['weight'] = $primary->weightG;
                }
                if ($primary->lengthCm !== null) {
                    $productPayload['length'] = $primary->lengthCm;
                }
                if ($primary->widthCm !== null) {
                    $productPayload['width'] = $primary->widthCm;
                }
                if ($primary->heightCm !== null) {
                    $productPayload['height'] = $primary->heightCm;
                }
                if ($primary->imagePath !== null) {
                    $productPayload['image_path'] = $primary->imagePath;
                }
                if ($primary->hasGalleryColumn && $primary->galleryPaths !== []) {
                    $productPayload['gallery_paths'] = $primary->galleryPaths;
                }

                $existingProduct->update($productPayload);
                $product = $existingProduct;
            } else {
                $localeData = CreateProduct::ensureLocaleFallbacks([
                    'name' => ['en' => $nameEn, 'id' => $nameId],
                    'description' => ['en' => $descEn, 'id' => $descId],
                ]);

                $product = Product::query()->create([
                    'slug' => $slug,
                    'name' => $localeData['name'],
                    'description' => $localeData['description'],
                    'weight' => $primary->weightG ?? 400,
                    'length' => $primary->lengthCm,
                    'width' => $primary->widthCm,
                    'height' => $primary->heightCm,
                    'is_enabled' => $primary->isEnabled ?? true,
                    'is_featured' => $primary->isFeatured ?? false,
                    'image_path' => $primary->imagePath,
                    'gallery_paths' => $primary->galleryPaths !== [] ? $primary->galleryPaths : null,
                ]);
            }

            // Sync Collections (collect union across group rows)
            $collectionSlugs = [];
            foreach ($rows as $r) {
                foreach ($r->collectionSlugs as $cSlug) {
                    $collectionSlugs[] = $cSlug;
                }
            }
            $collectionSlugs = array_values(array_unique($collectionSlugs));

            if ($collectionSlugs !== []) {
                $collectionIds = [];
                foreach ($collectionSlugs as $cSlug) {
                    if (isset($collectionsBySlug[$cSlug])) {
                        $collectionIds[] = $collectionsBySlug[$cSlug];
                    }
                }
                $product->collections()->sync($collectionIds);
            } elseif ($primary->hasCollectionsColumn && $options->syncEmptyCollections) {
                $product->collections()->sync([]);
            }

            // Sync Facets (collect union across group rows)
            $facetPairs = [];
            foreach ($rows as $r) {
                foreach ($r->facetPairs as $pair) {
                    $facetPairs[] = $pair;
                }
            }
            $facetPairs = array_values(array_unique($facetPairs));

            if ($facetPairs !== []) {
                $facetIds = [];
                foreach ($facetPairs as $pair) {
                    if (isset($facetsByPair[$pair])) {
                        $facetIds[] = $facetsByPair[$pair];
                    }
                }
                $product->facetValues()->sync($facetIds);
            }

            // Sync OptionGroups & OptionValues non-destructively
            /** @var array<string, OptionGroup> $groupCache */
            $groupCache = [];
            /** @var array<string, int> $valueIdCache */
            $valueIdCache = [];

            foreach ($rows as $rowDto) {
                foreach ($rowDto->options as $opt) {
                    $groupCode = $opt['code'];
                    if (! isset($groupCache[$groupCode])) {
                        $groupCache[$groupCode] = OptionGroup::query()->updateOrCreate(
                            ['product_id' => $product->id, 'code' => $groupCode],
                            [
                                'name' => ['en' => $opt['name'], 'id' => $opt['name']],
                                'display_type' => $opt['display_type'],
                            ],
                        );
                    }

                    $group = $groupCache[$groupCode];
                    $valCacheKey = "{$groupCode}:{$opt['value_code']}";

                    if (! isset($valueIdCache[$valCacheKey])) {
                        $isColorMode = in_array($opt['display_type'], ['color_swatch', 'variant_image'], true);
                        $matchedSwatch = $isColorMode ? ($swatchesByCode[$opt['value_code']] ?? null) : null;
                        $resolvedColors = $matchedSwatch?->resolvedColors();

                        $optVal = OptionValue::query()->updateOrCreate(
                            ['option_group_id' => $group->id, 'code' => $opt['value_code']],
                            [
                                'name' => ['en' => $opt['value'], 'id' => $opt['value']],
                                'color_swatch_id' => $matchedSwatch?->id,
                                'color_hex' => $resolvedColors[0] ?? $matchedSwatch?->hex,
                                'color_hexes' => $resolvedColors,
                                'swatch_image_path' => $matchedSwatch?->image_path,
                            ],
                        );

                        $valueIdCache[$valCacheKey] = $optVal->id;
                    }
                }
            }

            // Upsert Variants + InventoryService integration
            $variantsCreated = 0;
            $variantsUpdated = 0;

            foreach ($rows as $rowDto) {
                $existingVariant = ProductVariant::withTrashed()->where('sku', $rowDto->variantSku)->first();

                if ($existingVariant !== null && $existingVariant->product_id !== $product->id) {
                    throw new RuntimeException("SKU '{$rowDto->variantSku}' sudah digunakan oleh produk lain.");
                }

                if ($existingVariant !== null && $existingVariant->trashed()) {
                    if (! $options->restoreTrashed) {
                        throw new RuntimeException("SKU '{$rowDto->variantSku}' berada di Trash.");
                    }
                    $existingVariant->restore();
                }

                $optionLabel = implode(' / ', array_map(
                    static fn (array $o): string => $o['value'],
                    $rowDto->options,
                ));

                $fallbackVariantEn = $optionLabel !== ''
                    ? $optionLabel
                    : (string) ($product->getTranslation('name', 'en', false) ?: 'Default');
                $fallbackVariantId = $optionLabel !== ''
                    ? $optionLabel
                    : (string) ($product->getTranslation('name', 'id', false) ?: $fallbackVariantEn);

                $vNameEn = $rowDto->variantNameEn !== '' ? $rowDto->variantNameEn : ($rowDto->variantNameId !== '' ? $rowDto->variantNameId : $fallbackVariantEn);
                $vNameId = $rowDto->variantNameId !== '' ? $rowDto->variantNameId : ($rowDto->variantNameEn !== '' ? $rowDto->variantNameEn : $fallbackVariantId);

                if ($existingVariant !== null) {
                    $variantPayload = [
                        'price' => $rowDto->priceIdr,
                        'compare_at_price' => $rowDto->compareAtPriceIdr,
                    ];

                    if ($rowDto->variantNameEn !== '' || $rowDto->variantNameId !== '') {
                        $variantPayload['name'] = ['en' => $vNameEn, 'id' => $vNameId];
                    }
                    if ($rowDto->trackInventory !== null) {
                        $variantPayload['track_inventory'] = $rowDto->trackInventory;
                    }
                    if ($rowDto->lowStockThreshold !== null) {
                        $variantPayload['low_stock_threshold'] = $rowDto->lowStockThreshold;
                    }
                    if ($rowDto->variantWeightG !== null) {
                        $variantPayload['weight'] = $rowDto->variantWeightG;
                    }
                    if ($rowDto->variantLengthCm !== null) {
                        $variantPayload['length'] = $rowDto->variantLengthCm;
                    }
                    if ($rowDto->variantWidthCm !== null) {
                        $variantPayload['width'] = $rowDto->variantWidthCm;
                    }
                    if ($rowDto->variantHeightCm !== null) {
                        $variantPayload['height'] = $rowDto->variantHeightCm;
                    }
                    if ($rowDto->variantIsEnabled !== null) {
                        $variantPayload['is_enabled'] = $rowDto->variantIsEnabled;
                    }
                    if ($rowDto->variantImagePath !== null) {
                        $variantPayload['image_path'] = $rowDto->variantImagePath;
                    }

                    $existingVariant->update($variantPayload);

                    // Enforce Stock Policy strictly via InventoryService
                    if ($rowDto->stockOnHand !== null) {
                        if ($options->stockPolicy === ProductImportStockPolicy::OverwriteWithAudit) {
                            $this->inventoryService->setStock(
                                variant: $existingVariant,
                                targetStock: $rowDto->stockOnHand,
                                reason: "Import katalog #{$transfer->ulid}",
                                actor: $actor,
                                type: StockMovementType::Adjustment,
                            );
                        } elseif ($options->stockPolicy === ProductImportStockPolicy::AddDelta && $rowDto->stockOnHand > 0) {
                            $this->inventoryService->adjust(
                                variant: $existingVariant,
                                delta: $rowDto->stockOnHand,
                                type: StockMovementType::Restock,
                                reason: "Restock import katalog #{$transfer->ulid}",
                                actor: $actor,
                            );
                        }
                    }

                    $variant = $existingVariant;
                    $variantsUpdated++;
                } else {
                    $initialStock = max(0, $rowDto->stockOnHand ?? 0);

                    $variant = ProductVariant::query()->create([
                        'product_id' => $product->id,
                        'sku' => $rowDto->variantSku,
                        'name' => ['en' => $vNameEn, 'id' => $vNameId],
                        'price' => $rowDto->priceIdr,
                        'compare_at_price' => $rowDto->compareAtPriceIdr,
                        'stock_on_hand' => $initialStock,
                        'track_inventory' => $rowDto->trackInventory ?? true,
                        'low_stock_threshold' => $rowDto->lowStockThreshold ?? 5,
                        'weight' => $rowDto->variantWeightG ?? 0,
                        'length' => $rowDto->variantLengthCm,
                        'width' => $rowDto->variantWidthCm,
                        'height' => $rowDto->variantHeightCm,
                        'image_path' => $rowDto->variantImagePath,
                        'is_enabled' => $rowDto->variantIsEnabled ?? true,
                    ]);

                    $this->inventoryService->recordInitial($variant, $initialStock, $actor);
                    $variantsCreated++;
                }

                if ($rowDto->options !== []) {
                    $attachIds = [];
                    foreach ($rowDto->options as $opt) {
                        $key = "{$opt['code']}:{$opt['value_code']}";
                        if (isset($valueIdCache[$key])) {
                            $attachIds[] = $valueIdCache[$key];
                        }
                    }

                    if ($attachIds !== []) {
                        $variant->optionValues()->sync(array_values(array_unique($attachIds)));
                    }
                }
            }

            return [
                'product_created' => $productCreated,
                'variants_created' => $variantsCreated,
                'variants_updated' => $variantsUpdated,
            ];
        });
    }

    /**
     * @param  list<ProductImportRowData>  $rows
     * @param  callable(ProductImportRowData): string  $extractor
     */
    private function firstNonEmpty(array $rows, callable $extractor): string
    {
        foreach ($rows as $row) {
            $value = $extractor($row);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * Generate a downloadable XLSX error report containing the failed rows + row_number + error_reason.
     *
     * @param  list<array{row_number: int, values: array<string, string>, errors: list<string>}>  $failedRows
     */
    private function writeErrorReport(CatalogTransfer $transfer, array $failedRows): string
    {
        $relativePath = "catalog-transfers/errors/import-errors-{$transfer->ulid}.xlsx";
        $absolutePath = Storage::disk($transfer->source_disk)->path($relativePath);

        $canonicalHeaders = ProductSpreadsheetSchema::headers();
        $headers = ['row_number', 'error_reason', ...$canonicalHeaders];

        $reportRows = [];
        foreach ($failedRows as $failed) {
            $row = [
                $failed['row_number'],
                implode('; ', $failed['errors']),
            ];

            foreach ($canonicalHeaders as $col) {
                $row[] = $failed['values'][$col] ?? '';
            }

            $reportRows[] = $row;
        }

        $this->writer->writeSingleSheet(
            absolutePath: $absolutePath,
            format: 'xlsx',
            headers: $headers,
            rows: $reportRows,
            sheetName: 'Error Report',
        );

        return $relativePath;
    }
}
