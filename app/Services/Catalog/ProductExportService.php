<?php

namespace App\Services\Catalog;

use App\Enums\CatalogTransferStatus;
use App\Models\CatalogTransfer;
use App\Models\Collection;
use App\Models\ColorSwatch;
use App\Models\Facet;
use App\Models\FacetValue;
use App\Models\OptionGroup;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProductExportService
{
    public const int SYNC_VARIANT_THRESHOLD = 500;

    public function __construct(
        private readonly SpreadsheetWriter $writer,
    ) {}

    /**
     * Build a filtered Eloquent query for products to export.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    public function buildProductQuery(array $filters = []): Builder
    {
        $query = Product::query();

        $productIds = $filters['product_ids'] ?? null;
        if (is_array($productIds) && $productIds !== []) {
            $ids = array_values(array_filter(array_map('intval', $productIds), static fn (int $id): bool => $id > 0));
            if ($ids !== []) {
                $query->whereIn('id', $ids);
            }
        }

        if (isset($filters['is_enabled']) && $filters['is_enabled'] !== '') {
            $query->where('is_enabled', (bool) $filters['is_enabled']);
        }

        if (isset($filters['is_featured']) && $filters['is_featured'] !== '') {
            $query->where('is_featured', (bool) $filters['is_featured']);
        }

        $collectionIds = $filters['collection_ids'] ?? null;
        if (is_array($collectionIds) && $collectionIds !== []) {
            $cIds = array_values(array_filter(array_map('intval', $collectionIds), static fn (int $id): bool => $id > 0));
            if ($cIds !== []) {
                $query->whereHas('collections', static fn (Builder $q): Builder => $q->whereIn('collections.id', $cIds));
            }
        }

        $stockLevel = $filters['stock_level'] ?? null;
        if (is_string($stockLevel) && $stockLevel !== '') {
            match ($stockLevel) {
                'out_of_stock' => $query->whereHas('variants', static fn (Builder $vq): Builder => $vq
                    ->where('track_inventory', true)
                    ->where('stock_on_hand', '<=', 0)),
                'low_stock' => $query->whereHas('variants', static fn (Builder $vq): Builder => $vq
                    ->where('track_inventory', true)
                    ->where('stock_on_hand', '>', 0)
                    ->whereColumn('stock_on_hand', '<=', 'low_stock_threshold')),
                'untracked' => $query->whereHas('variants', static fn (Builder $vq): Builder => $vq
                    ->where('track_inventory', false)),
                default => null,
            };
        }

        return $query;
    }

    /**
     * Estimate how many variant rows will be produced for the given filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function estimateVariantCount(array $filters = []): int
    {
        $includeDisabledVariants = (bool) ($filters['include_disabled_variants'] ?? true);
        $productIds = $this->buildProductQuery($filters)->select('id');

        return ProductVariant::query()
            ->whereIn('product_id', $productIds)
            ->when(! $includeDisabledVariants, static fn (Builder $q): Builder => $q->where('is_enabled', true))
            ->count();
    }

    /**
     * Export matching products & variants into an XLSX or CSV file at the target absolute path.
     *
     * @param  array<string, mixed>  $filters
     * @return array{products: int, variants: int}
     */
    public function exportToPath(string $absolutePath, string $format = 'xlsx', array $filters = []): array
    {
        $stats = ['products' => 0, 'variants' => 0];
        $includeDisabledVariants = (bool) ($filters['include_disabled_variants'] ?? true);
        $plainDescription = ($filters['description_format'] ?? 'html') === 'plain';

        $rows = $this->streamRows($filters, $includeDisabledVariants, $plainDescription, $stats);

        $this->writer->writeSingleSheet(
            absolutePath: $absolutePath,
            format: $format,
            headers: ProductSpreadsheetSchema::headers(),
            rows: $rows,
            sheetName: 'Products',
        );

        return $stats;
    }

    /**
     * Execute an export tied to a persisted CatalogTransfer tracking record.
     */
    public function runTransfer(CatalogTransfer $transfer): CatalogTransfer
    {
        $transfer->update([
            'status' => CatalogTransferStatus::Processing,
            'started_at' => now(),
        ]);

        $startedAt = microtime(true);
        $format = $transfer->format === 'csv' ? 'csv' : 'xlsx';
        $relativePath = "catalog-transfers/exports/karima-products-{$transfer->ulid}.{$format}";
        $disk = Storage::disk($transfer->source_disk);
        $absolutePath = $disk->path($relativePath);

        /** @var array<string, mixed> $filters */
        $filters = is_array($transfer->options) ? $transfer->options : [];

        try {
            $stats = $this->exportToPath($absolutePath, $format, $filters);
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

            $transfer->update([
                'status' => CatalogTransferStatus::Completed,
                'result_path' => $relativePath,
                'total_rows' => $stats['variants'],
                'processed_rows' => $stats['variants'],
                'summary' => [
                    'products_exported' => $stats['products'],
                    'variants_exported' => $stats['variants'],
                    'duration_ms' => $durationMs,
                ],
                'finished_at' => now(),
                'expires_at' => now()->addDays(7),
            ]);

            activity('catalog')
                ->performedOn($transfer)
                ->causedBy($transfer->user)
                ->withProperties([
                    'transfer_ulid' => $transfer->ulid,
                    'format' => $format,
                    'products_exported' => $stats['products'],
                    'variants_exported' => $stats['variants'],
                    'duration_ms' => $durationMs,
                ])
                ->log('Menjalankan export katalog produk');
        } catch (Throwable $e) {
            $transfer->update([
                'status' => CatalogTransferStatus::Failed,
                'summary' => [
                    'error' => $e->getMessage(),
                ],
                'finished_at' => now(),
            ]);

            throw $e;
        }

        return $transfer->refresh();
    }

    /**
     * Generate a dynamic multi-sheet XLSX template with instructions and live DB references.
     */
    public function exportTemplateToPath(string $absolutePath): void
    {
        $referenceRows = $this->buildReferenceRows();

        $this->writer->writeMultiSheetXlsx($absolutePath, [
            [
                'name' => 'Products',
                'headers' => ProductSpreadsheetSchema::headers(),
                'rows' => ProductSpreadsheetSchema::templateExampleRows(),
            ],
            [
                'name' => 'Petunjuk',
                'headers' => ['Kolom / Topik', 'Aturan & Penjelasan'],
                'rows' => array_slice(ProductSpreadsheetSchema::templateInstructionRows(), 1),
            ],
            [
                'name' => 'Referensi',
                'headers' => ['Tipe Referensi', 'Kode / Slug (Gunakan di Sheet Products)', 'Nama / Detail'],
                'rows' => $referenceRows,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{products: int, variants: int}  $stats
     * @return Generator<int, list<bool|float|int|string|null>>
     */
    private function streamRows(array $filters, bool $includeDisabledVariants, bool $plainDescription, array &$stats): Generator
    {
        $query = $this->buildProductQuery($filters)
            ->with([
                'collections',
                'facetValues.facet',
                'optionGroups' => static fn ($q) => $q->orderBy('id'),
                'variants' => static fn ($q) => $q
                    ->when(! $includeDisabledVariants, static fn (Builder $vq): Builder => $vq->where('is_enabled', true))
                    ->orderBy('id')
                    ->with(['optionValues.optionGroup']),
            ])
            ->orderBy('id');

        foreach ($query->lazyById(200) as $product) {
            $variants = $product->variants;
            if ($variants->isEmpty()) {
                continue;
            }

            $stats['products']++;

            $collectionsPipe = $product->collections
                ->pluck('slug')
                ->filter(static fn ($s): bool => is_string($s) && $s !== '')
                ->values()
                ->implode('|');

            $facetsPipe = $product->facetValues
                ->map(static function (FacetValue $fv): ?string {
                    $facetCode = $fv->facet?->code;
                    if ($facetCode === null || $facetCode === '') {
                        return null;
                    }

                    return "{$facetCode}:{$fv->code}";
                })
                ->filter()
                ->values()
                ->implode('|');

            $galleryPipe = is_array($product->gallery_paths)
                ? implode('|', array_values(array_filter($product->gallery_paths, static fn (string $p): bool => $p !== '')))
                : '';

            $optionGroupsOrdered = $product->optionGroups->values();
            $groupOrderIndex = [];
            foreach ($optionGroupsOrdered as $idx => $group) {
                $groupOrderIndex[$group->id] = $idx;
            }

            $nameEn = (string) $product->getTranslation('name', 'en', false);
            $nameId = (string) $product->getTranslation('name', 'id', false);
            $descEn = (string) $product->getTranslation('description', 'en', false);
            $descId = (string) $product->getTranslation('description', 'id', false);

            if ($plainDescription) {
                $descEn = ProductSpreadsheetSchema::htmlToPlainText($descEn);
                $descId = ProductSpreadsheetSchema::htmlToPlainText($descId);
            }

            foreach ($variants as $variant) {
                $stats['variants']++;

                /** @var list<array{name: string, display_type: string, value: string}> $optionSlots */
                $optionSlots = [];
                $sortedValues = $variant->optionValues
                    ->sortBy(static fn (OptionValue $ov): int => $groupOrderIndex[$ov->option_group_id] ?? 999)
                    ->values();

                foreach ($sortedValues->take(ProductSpreadsheetSchema::MAX_OPTION_DIMENSIONS) as $optVal) {
                    /** @var OptionGroup|null $group */
                    $group = $optVal->optionGroup;
                    if ($group === null) {
                        continue;
                    }

                    $optionSlots[] = [
                        'name' => (string) ($group->getTranslation('name', 'en', false) ?: $group->getTranslation('name', 'id', false) ?: $group->code),
                        'display_type' => $group->display_type ?: 'pill',
                        'value' => (string) ($optVal->getTranslation('name', 'en', false) ?: $optVal->getTranslation('name', 'id', false) ?: $optVal->code),
                    ];
                }

                $variantNameEn = (string) $variant->getTranslation('name', 'en', false);
                $variantNameId = (string) $variant->getTranslation('name', 'id', false);

                yield [
                    $product->slug,
                    $nameEn,
                    $nameId,
                    $descEn,
                    $descId,
                    $product->is_enabled ? 1 : 0,
                    $product->is_featured ? 1 : 0,
                    $collectionsPipe,
                    $facetsPipe,
                    $product->weight,
                    $product->length,
                    $product->width,
                    $product->height,
                    $variant->sku,
                    $variantNameEn,
                    $variantNameId,
                    $variant->price,
                    $variant->compare_at_price,
                    $variant->stock_on_hand,
                    $variant->track_inventory ? 1 : 0,
                    $variant->low_stock_threshold,
                    $variant->weight,
                    $variant->length,
                    $variant->width,
                    $variant->height,
                    $variant->is_enabled ? 1 : 0,
                    $optionSlots[0]['name'] ?? '',
                    $optionSlots[0]['display_type'] ?? '',
                    $optionSlots[0]['value'] ?? '',
                    $optionSlots[1]['name'] ?? '',
                    $optionSlots[1]['display_type'] ?? '',
                    $optionSlots[1]['value'] ?? '',
                    $optionSlots[2]['name'] ?? '',
                    $optionSlots[2]['display_type'] ?? '',
                    $optionSlots[2]['value'] ?? '',
                    $product->image_path ?? '',
                    $galleryPipe,
                    $variant->image_path ?? '',
                ];
            }
        }
    }

    /**
     * @return list<list<string>>
     */
    private function buildReferenceRows(): array
    {
        $rows = [];

        foreach (Collection::query()->orderBy('sort_order')->orderBy('slug')->get() as $collection) {
            $label = (string) ($collection->getTranslation('name', 'id', false) ?: $collection->getTranslation('name', 'en', false) ?: $collection->slug);
            $rows[] = ['Collection (collections)', $collection->slug, $label];
        }

        foreach (ColorSwatch::query()->orderBy('sort_order')->orderBy('name')->get() as $swatch) {
            $hexes = implode(', ', $swatch->resolvedColors());
            $rows[] = ['Color Swatch (option value)', $swatch->name, "code: {$swatch->code} ({$hexes})"];
        }

        foreach (Facet::query()->with('values')->orderBy('code')->get() as $facet) {
            $facetName = (string) ($facet->getTranslation('name', 'id', false) ?: $facet->getTranslation('name', 'en', false) ?: $facet->code);
            foreach ($facet->values as $val) {
                $valName = (string) ($val->getTranslation('name', 'id', false) ?: $val->getTranslation('name', 'en', false) ?: $val->code);
                $rows[] = ['Facet (facets)', "{$facet->code}:{$val->code}", "{$facetName}: {$valName}"];
            }
        }

        if ($rows === []) {
            $rows[] = ['Info', '-', 'Belum ada data koleksi, color swatch, atau facet di database.'];
        }

        return $rows;
    }
}
