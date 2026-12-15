<?php

namespace App\Services;

use App\Models\ColorSwatch;
use App\Models\OptionGroup;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductVariantSyncService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
    ) {}

    /**
     * Build live Cartesian product matrix rows directly in form state (works before Product is saved!).
     * Preserves user-edited price, stock, SKU, weight, image_path, and enabled state for matching combinations.
     *
     * @param  array<int, array<string, mixed>>  $optionGroupsInput
     * @param  array<int|string, array<string, mixed>>  $existingRows
     * @return array<int, array<string, mixed>>
     */
    public function buildMatrixRows(
        string $productSlug,
        array $optionGroupsInput,
        array $existingRows = [],
        int $defaultPrice = 0,
        int $defaultStock = 10,
        ?int $defaultCompareAtPrice = null,
    ): array {
        $normalizedGroups = $this->normalizeOptionGroups($optionGroupsInput);

        if ($normalizedGroups === []) {
            return [];
        }

        $existingByKey = [];
        foreach ($existingRows as $row) {
            $key = (string) ($row['combination_key'] ?? '');
            if ($key !== '') {
                $existingByKey[$key] = $row;
            }
        }

        $combinations = $this->cartesian($normalizedGroups);
        $skuPrefix = strtoupper(Str::slug($productSlug !== '' ? $productSlug : 'PRD'));
        $rows = [];

        foreach ($combinations as $combo) {
            $keyParts = [];
            $labelParts = [];
            $skuParts = [];
            $optionPairs = [];

            foreach ($combo as $entry) {
                $valCode = $entry['value_code'];
                $keyParts[] = "{$entry['group_code']}:{$valCode}";
                $labelParts[] = $entry['value_name'];
                $skuParts[] = strtoupper($valCode);
                $optionPairs[] = [
                    'group_code' => $entry['group_code'],
                    'group_name' => $entry['group_name'],
                    'value_code' => $valCode,
                    'value_name' => $entry['value_name'],
                ];
            }

            $combinationKey = implode('|', $keyParts);
            $label = implode(' / ', $labelParts);
            $prev = $existingByKey[$combinationKey] ?? null;

            $rows[] = [
                'id' => $prev['id'] ?? null,
                'combination_key' => $combinationKey,
                'label' => $label,
                'option_pairs' => $optionPairs,
                'sku' => isset($prev['sku']) && (string) $prev['sku'] !== ''
                    ? (string) $prev['sku']
                    : "{$skuPrefix}-".implode('-', $skuParts),
                'price' => isset($prev['price']) ? (int) $prev['price'] : $defaultPrice,
                'compare_at_price' => array_key_exists('compare_at_price', $prev ?? [])
                    ? (is_numeric($prev['compare_at_price']) && (int) $prev['compare_at_price'] > 0 ? (int) $prev['compare_at_price'] : null)
                    : $defaultCompareAtPrice,
                'stock_on_hand' => isset($prev['stock_on_hand']) ? (int) $prev['stock_on_hand'] : $defaultStock,
                'original_stock_on_hand' => array_key_exists('original_stock_on_hand', $prev ?? []) ? $prev['original_stock_on_hand'] : null,
                'track_inventory' => isset($prev['track_inventory']) ? (bool) $prev['track_inventory'] : true,
                'low_stock_threshold' => isset($prev['low_stock_threshold']) ? max(0, (int) $prev['low_stock_threshold']) : 5,
                'weight' => isset($prev['weight']) ? (int) $prev['weight'] : 0,
                'image_asset_id' => $this->normalizeAssetId($prev['image_asset_id'] ?? null),
                'image_asset_id_use_upload' => (bool) ($prev['image_asset_id_use_upload'] ?? false),
                'image_path' => $prev['image_path'] ?? null,
                'is_enabled' => isset($prev['is_enabled']) ? (bool) $prev['is_enabled'] : true,
            ];
        }

        return $rows;
    }

    /**
     * Apply non-empty bulk price, compare-at price, and/or stock to existing matrix rows.
     * Blank fields leave existing per-variant values untouched; compare-at price 0 clears it.
     *
     * @param  array<int|string, array<string, mixed>>  $rows
     * @return array{rows: array<int|string, array<string, mixed>>, applied_fields: list<string>}
     */
    public function applyBulkValues(
        array $rows,
        mixed $rawPrice,
        mixed $rawCompareAtPrice,
        mixed $rawStock,
    ): array {
        $price = $this->parseBulkNonNegativeInt($rawPrice);
        $compareInput = $this->parseBulkNonNegativeInt($rawCompareAtPrice);
        $stock = $this->parseBulkNonNegativeInt($rawStock);

        $appliedFields = [];
        if ($price !== null) {
            $appliedFields[] = 'price';
        }
        if ($compareInput !== null) {
            $appliedFields[] = 'compare_at_price';
        }
        if ($stock !== null) {
            $appliedFields[] = 'stock_on_hand';
        }

        if ($appliedFields === [] || $rows === []) {
            return [
                'rows' => $rows,
                'applied_fields' => $appliedFields,
            ];
        }

        $updated = array_map(static function (array $row) use ($price, $compareInput, $stock): array {
            if ($price !== null) {
                $row['price'] = $price;
            }

            if ($compareInput !== null) {
                $row['compare_at_price'] = $compareInput > 0 ? $compareInput : null;
            }

            if ($stock !== null) {
                $row['stock_on_hand'] = $stock;
            }

            return $row;
        }, $rows);

        return [
            'rows' => $updated,
            'applied_fields' => $appliedFields,
        ];
    }

    private function parseBulkNonNegativeInt(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return max(0, (int) $value);
    }

    /**
     * Hydrate Shopify/Shopee-style form state from an existing Product model.
     *
     * @return array<string, mixed>
     */
    public function hydrateFormState(Product $product): array
    {
        $product->load('optionGroups.values.colorSwatch', 'variants.optionValues.optionGroup');

        $hasVariants = $product->optionGroups->isNotEmpty() || $product->variants->count() > 1;
        $firstVariant = $product->variants->first();

        $variantOptions = $product->optionGroups->map(static function (OptionGroup $group): array {
            $displayType = $group->display_type ?: 'pill';
            $isColorMode = in_array($displayType, ['color_swatch', 'variant_image'], true);

            return [
                'name' => (string) ($group->getTranslation('name', 'en') ?: $group->getTranslation('name', 'id')),
                'display_type' => $displayType,
                'color_swatch_ids' => $isColorMode
                    ? $group->values->pluck('color_swatch_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->values()->all()
                    : [],
                'values' => $group->values->map(
                    static fn (OptionValue $v): string => (string) ($v->getTranslation('name', 'en') ?: $v->getTranslation('name', 'id')),
                )->values()->all(),
            ];
        })->values()->all();

        $variantRows = $product->variants->map(static function (ProductVariant $variant): array {
            $pairs = [];
            $keyParts = [];
            $labelParts = [];

            foreach ($variant->optionValues as $optVal) {
                $group = $optVal->optionGroup;
                $groupCode = $group !== null ? $group->code : 'option';
                $groupName = $group !== null ? (string) ($group->getTranslation('name', 'en') ?: $group->getTranslation('name', 'id')) : 'Option';
                $valName = (string) ($optVal->getTranslation('name', 'en') ?: $optVal->getTranslation('name', 'id'));

                $keyParts[] = "{$groupCode}:{$optVal->code}";
                $labelParts[] = $valName;
                $pairs[] = [
                    'group_code' => $groupCode,
                    'group_name' => $groupName,
                    'value_code' => $optVal->code,
                    'value_name' => $valName,
                ];
            }

            $fallbackLabel = (string) ($variant->getTranslation('name', 'en') ?: $variant->getTranslation('name', 'id'));

            return [
                'id' => $variant->id,
                'combination_key' => $keyParts !== [] ? implode('|', $keyParts) : "variant:{$variant->id}",
                'label' => $labelParts !== [] ? implode(' / ', $labelParts) : $fallbackLabel,
                'option_pairs' => $pairs,
                'sku' => $variant->sku,
                'price' => $variant->price,
                'compare_at_price' => $variant->compare_at_price,
                'stock_on_hand' => $variant->stock_on_hand,
                'original_stock_on_hand' => $variant->stock_on_hand,
                'track_inventory' => $variant->track_inventory,
                'low_stock_threshold' => $variant->low_stock_threshold,
                'weight' => $variant->weight,
                'image_asset_id' => $variant->image_asset_id,
                'image_asset_id_use_upload' => $variant->image_asset_id === null
                    && is_string($variant->image_path)
                    && $variant->image_path !== ''
                    && ! str_contains($variant->image_path, '://')
                    && ! str_starts_with($variant->image_path, '//'),
                'image_path' => $variant->image_path,
                'is_enabled' => $variant->is_enabled,
            ];
        })->values()->all();

        return [
            'has_variants' => $hasVariants,
            'simple_price' => $firstVariant !== null ? $firstVariant->price : 0,
            'simple_compare_at_price' => $firstVariant?->compare_at_price,
            'simple_stock' => $firstVariant !== null ? $firstVariant->stock_on_hand : 10,
            'simple_original_stock' => $firstVariant !== null ? $firstVariant->stock_on_hand : null,
            'simple_track_inventory' => $firstVariant !== null ? $firstVariant->track_inventory : true,
            'simple_low_stock_threshold' => $firstVariant !== null ? $firstVariant->low_stock_threshold : 5,
            'simple_sku' => $firstVariant !== null ? $firstVariant->sku : strtoupper(Str::slug($product->slug)).'-DEF',
            'bulk_price' => null,
            'bulk_compare_at_price' => null,
            'bulk_stock' => null,
            'variant_options' => $variantOptions,
            'variant_rows' => $variantRows,
        ];
    }

    /**
     * Copy variant image paths across sizes that share the same color option value.
     * Only variant rows without an image are filled, so manual overrides stay intact.
     * The stored path is reused, so no extra media file is written per size.
     *
     * @param  array<int|string, array<string, mixed>>  $rows
     * @param  array<int, array<string, mixed>>  $optionGroupsInput
     * @return array{rows: array<int|string, array<string, mixed>>, updated: int}
     */
    public function propagateImagesByColor(array $rows, array $optionGroupsInput, int|string|null $onlyRowKey = null): array
    {
        $colorCodes = $this->colorGroupCodes($optionGroupsInput);

        if ($colorCodes === [] || $rows === []) {
            return ['rows' => $rows, 'updated' => 0];
        }

        $rowColorKeys = [];
        foreach ($rows as $key => $row) {
            $rowColorKeys[$key] = $this->rowColorKeys($row, $colorCodes);
        }

        $scopeKeys = array_keys($rows);
        if ($onlyRowKey !== null && isset($rowColorKeys[$onlyRowKey]) && $rowColorKeys[$onlyRowKey] !== []) {
            $scopeKeys = array_keys(array_filter(
                $rowColorKeys,
                static fn (array $keys): bool => array_intersect($keys, $rowColorKeys[$onlyRowKey]) !== [],
            ));
        }

        /** @var array<string, array{image_asset_id: int|null, image_path: string|null}> $colorMedia */
        $colorMedia = [];
        foreach ($scopeKeys as $key) {
            $assetId = $this->normalizeAssetId($rows[$key]['image_asset_id'] ?? null);
            $image = $this->normalizeImagePath($rows[$key]['image_path'] ?? null);
            if ($assetId === null && $image === null) {
                continue;
            }
            foreach ($rowColorKeys[$key] as $colorKey) {
                $colorMedia[$colorKey] ??= [
                    'image_asset_id' => $assetId,
                    'image_path' => $image,
                ];
            }
        }

        $updated = 0;
        foreach ($scopeKeys as $key) {
            $rawAssetId = $rows[$key]['image_asset_id'] ?? null;
            $rawImage = $rows[$key]['image_path'] ?? null;

            if (
                $this->normalizeAssetId($rawAssetId) !== null
                || $this->normalizeImagePath($rawImage) !== null
                || $this->isPendingUpload($rawImage)
            ) {
                continue;
            }
            foreach ($rowColorKeys[$key] as $colorKey) {
                if (isset($colorMedia[$colorKey])) {
                    $media = $colorMedia[$colorKey];
                    $rows[$key]['image_asset_id'] = $media['image_asset_id'];
                    $rows[$key]['image_path'] = $media['image_path'];
                    $rows[$key]['image_asset_id_use_upload'] = $media['image_asset_id'] === null && $media['image_path'] !== null;
                    $updated++;
                    break;
                }
            }
        }

        return ['rows' => $rows, 'updated' => $updated];
    }

    /**
     * Option group codes that represent garment colors ("Warna", "Color", or swatch/image displays).
     *
     * @param  array<int, array<string, mixed>>  $optionGroupsInput
     * @return array<int, string>
     */
    public function colorGroupCodes(array $optionGroupsInput): array
    {
        $codes = [];

        foreach ($optionGroupsInput as $group) {
            $name = trim((string) ($group['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $isColorDisplay = in_array((string) ($group['display_type'] ?? 'pill'), ['color_swatch', 'variant_image'], true);
            $isColorName = Str::contains(Str::lower($name), ['warna', 'color', 'colour']);

            if ($isColorDisplay || $isColorName) {
                $codes[] = Str::slug($name);
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * Synchronize the form's simple or multi-dimensional variant state into DB tables atomically.
     *
     * @param  array<string, mixed>  $state
     */
    public function syncToDatabase(Product $product, array $state): void
    {
        $hasVariants = (bool) ($state['has_variants'] ?? false);

        DB::transaction(function () use ($product, $state, $hasVariants): void {
            if (! $hasVariants) {
                $this->syncSimpleProduct($product, $state);

                return;
            }

            /** @var array<int, array<string, mixed>> $optionInputs */
            $optionInputs = is_array($state['variant_options'] ?? null) ? array_values($state['variant_options']) : [];
            /** @var array<int, array<string, mixed>> $rows */
            $rows = is_array($state['variant_rows'] ?? null) ? array_values($state['variant_rows']) : [];

            if ($rows === [] && $optionInputs !== []) {
                $bulkPrice = $this->parseBulkNonNegativeInt($state['bulk_price'] ?? null) ?? 0;
                $bulkStock = $this->parseBulkNonNegativeInt($state['bulk_stock'] ?? null) ?? 10;
                $rawBulkCompare = $this->parseBulkNonNegativeInt($state['bulk_compare_at_price'] ?? null);
                $bulkCompare = $rawBulkCompare !== null && $rawBulkCompare > 0 ? $rawBulkCompare : null;

                $rows = $this->buildMatrixRows(
                    $product->slug,
                    $optionInputs,
                    [],
                    $bulkPrice,
                    $bulkStock,
                    $bulkCompare,
                );
            } elseif ($rows !== []) {
                $rows = $this->applyBulkValues(
                    $rows,
                    $state['bulk_price'] ?? null,
                    $state['bulk_compare_at_price'] ?? null,
                    $state['bulk_stock'] ?? null,
                )['rows'];
            }

            $normalizedGroups = $this->normalizeOptionGroups($optionInputs);

            // 1a. New size rows in the same color inherit the color photo that already exists.
            $rows = $this->propagateImagesByColor($rows, $optionInputs)['rows'];

            // 1. Sync OptionGroups & OptionValues (including display_type & color swatch metadata)
            // Match existing DB records by code/swatch/name so migrated hex codes (e.g. #a68483)
            // are updated in place instead of deleted and recreated with swatch slugs.
            $existingGroups = $product->optionGroups()->with('values')->get();
            $referencedRowPairs = $this->collectReferencedRowPairs($rows);

            /** @var array<string, int> $valueLookup */
            $valueLookup = [];
            $keptGroupIds = [];

            foreach ($normalizedGroups as $groupData) {
                $existingGroup = $this->findMatchingOptionGroup($existingGroups, $groupData['code'], $keptGroupIds);

                if ($existingGroup !== null) {
                    $oldGroupCode = $existingGroup->code;
                    $targetGroupCode = $existingGroup->code !== '' ? $existingGroup->code : $groupData['code'];
                    $existingGroup->update([
                        'code' => $targetGroupCode,
                        'name' => ['en' => $groupData['name'], 'id' => $groupData['name']],
                        'display_type' => $groupData['display_type'],
                    ]);
                    $group = $existingGroup;
                } else {
                    $oldGroupCode = $groupData['code'];
                    $group = OptionGroup::query()->create([
                        'product_id' => $product->id,
                        'code' => $groupData['code'],
                        'name' => ['en' => $groupData['name'], 'id' => $groupData['name']],
                        'display_type' => $groupData['display_type'],
                    ]);
                }

                $keptGroupIds[] = $group->id;

                $existingValues = $existingGroup !== null ? $existingGroup->values : collect();
                $keptValueIds = [];

                foreach ($groupData['values'] as $valItem) {
                    $existingValue = $this->findMatchingOptionValue($existingValues, $valItem, $keptValueIds);
                    $valuePayload = [
                        'name' => ['en' => $valItem['name'], 'id' => $valItem['name']],
                        'color_swatch_id' => $valItem['color_swatch_id'],
                        'color_hex' => $valItem['color_hex'],
                        'color_hexes' => $valItem['color_hexes'],
                        'swatch_image_path' => $valItem['swatch_image_path'],
                    ];

                    if ($existingValue !== null) {
                        $preservedCode = $existingValue->code !== '' ? $existingValue->code : $valItem['code'];
                        $existingValue->update([
                            'code' => $preservedCode,
                            ...$valuePayload,
                        ]);
                        $optVal = $existingValue;
                    } else {
                        $optVal = OptionValue::query()->create([
                            'option_group_id' => $group->id,
                            'code' => $valItem['code'],
                            ...$valuePayload,
                        ]);
                    }

                    $keptValueIds[] = $optVal->id;
                    $this->registerOptionValueLookup(
                        $valueLookup,
                        $optVal->id,
                        [$group->code, $groupData['code'], $oldGroupCode],
                        [$optVal->code, $valItem['code'], Str::slug($valItem['name'])],
                    );
                }

                if ($existingGroup !== null && in_array($groupData['display_type'], ['color_swatch', 'variant_image'], true)) {
                    foreach ($existingValues as $unmatchedVal) {
                        if (in_array($unmatchedVal->id, $keptValueIds, true) || $unmatchedVal->color_swatch_id !== null) {
                            continue;
                        }

                        if (! $this->isValueReferencedInRows($referencedRowPairs, [$oldGroupCode, $group->code, $groupData['code']], $unmatchedVal->code)) {
                            continue;
                        }

                        $keptValueIds[] = $unmatchedVal->id;
                        $unmatchedName = (string) ($unmatchedVal->getTranslation('name', 'en') ?: $unmatchedVal->getTranslation('name', 'id'));
                        $this->registerOptionValueLookup(
                            $valueLookup,
                            $unmatchedVal->id,
                            [$group->code, $groupData['code'], $oldGroupCode],
                            [$unmatchedVal->code, Str::slug($unmatchedName)],
                        );
                    }
                }

                OptionValue::query()
                    ->where('option_group_id', $group->id)
                    ->whereNotIn('id', $keptValueIds)
                    ->delete();
            }

            OptionGroup::query()
                ->where('product_id', $product->id)
                ->whereNotIn('id', $keptGroupIds)
                ->delete();

            // 2. Sync ProductVariants & OptionValue Pivot
            $keptVariantIds = [];

            foreach ($rows as $row) {
                $optionPairs = is_array($row['option_pairs'] ?? null) ? $row['option_pairs'] : [];
                $pairNames = array_values(array_filter(array_map(
                    static fn (mixed $pair): string => is_array($pair) ? trim((string) ($pair['value_name'] ?? '')) : '',
                    $optionPairs,
                ), static fn (string $v): bool => $v !== ''));
                $label = $pairNames !== []
                    ? implode(' / ', $pairNames)
                    : trim((string) ($row['label'] ?? 'Default'));
                $rawSku = trim((string) ($row['sku'] ?? ''));
                $variantId = isset($row['id']) && is_numeric($row['id']) ? (int) $row['id'] : null;

                $variant = $variantId !== null
                    ? ProductVariant::query()->where('product_id', $product->id)->find($variantId)
                    : null;

                if ($variant === null && $rawSku !== '') {
                    $variant = ProductVariant::withTrashed()
                        ->where('product_id', $product->id)
                        ->where('sku', $rawSku)
                        ->first();
                    if ($variant !== null && $variant->trashed()) {
                        $variant->restore();
                    }
                }

                $sku = $this->resolveUniqueSku($rawSku !== '' ? $rawSku : strtoupper(Str::slug($product->slug)).'-VAR', $variant?->id);
                $imageAssetId = $this->normalizeAssetId($row['image_asset_id'] ?? null);
                $imagePath = $this->normalizeImagePath($row['image_path'] ?? null);

                if ((bool) ($row['image_asset_id_use_upload'] ?? false) && $imagePath !== null) {
                    $imageAssetId = null;
                }

                $submittedStock = max(0, (int) ($row['stock_on_hand'] ?? 0));
                $originalStock = isset($row['original_stock_on_hand']) && is_numeric($row['original_stock_on_hand'])
                    ? (int) $row['original_stock_on_hand']
                    : null;
                $trackInventory = array_key_exists('track_inventory', $row) ? (bool) $row['track_inventory'] : true;
                $lowStockThreshold = max(0, (int) ($row['low_stock_threshold'] ?? 5));

                $variantPrice = max(0, (int) ($row['price'] ?? 0));
                $rawCompareAt = $row['compare_at_price'] ?? null;
                $compareAtPrice = is_numeric($rawCompareAt) && (int) $rawCompareAt > $variantPrice
                    ? (int) $rawCompareAt
                    : null;

                $payload = [
                    'product_id' => $product->id,
                    'sku' => $sku,
                    'price' => $variantPrice,
                    'compare_at_price' => $compareAtPrice,
                    'track_inventory' => $trackInventory,
                    'low_stock_threshold' => $lowStockThreshold,
                    'weight' => max(0, (int) ($row['weight'] ?? 0)),
                    'image_asset_id' => $imageAssetId,
                    'image_path' => $imagePath,
                    'is_enabled' => isset($row['is_enabled']) ? (bool) $row['is_enabled'] : true,
                ];

                if ($variant === null || ! $this->hasFilledTranslation($variant, 'name')) {
                    $payload['name'] = $this->buildVariantName($product, $label);
                }

                if ($variant !== null) {
                    $variant->update($payload);

                    // Prevent stale stock overwrite if admin did not modify the stock field
                    if ($originalStock === null || $submittedStock !== $originalStock) {
                        $this->inventoryService->setStock(
                            variant: $variant,
                            targetStock: $submittedStock,
                            reason: 'Penyesuaian stok dari halaman Edit Produk',
                        );
                    }
                } else {
                    $variant = ProductVariant::query()->create([
                        ...$payload,
                        'stock_on_hand' => $submittedStock,
                    ]);
                    $this->inventoryService->recordInitial($variant, $submittedStock);
                }

                $keptVariantIds[] = $variant->id;

                $attachIds = [];
                $pairs = $row['option_pairs'] ?? [];
                if (is_array($pairs)) {
                    foreach ($pairs as $pair) {
                        if (! is_array($pair)) {
                            continue;
                        }

                        $pairGroupCode = (string) ($pair['group_code'] ?? '');
                        $pairValueCode = (string) ($pair['value_code'] ?? '');
                        $lookupKey = "{$pairGroupCode}:{$pairValueCode}";

                        if (isset($valueLookup[$lookupKey])) {
                            $attachIds[] = $valueLookup[$lookupKey];

                            continue;
                        }

                        $slugGroup = Str::slug((string) ($pair['group_name'] ?? $pairGroupCode));
                        $slugValue = Str::slug((string) ($pair['value_name'] ?? $pairValueCode));
                        $fallbackKey = "{$slugGroup}:{$slugValue}";

                        if ($slugGroup !== '' && $slugValue !== '' && isset($valueLookup[$fallbackKey])) {
                            $attachIds[] = $valueLookup[$fallbackKey];
                        }
                    }
                }

                if ($attachIds !== []) {
                    $variant->optionValues()->sync(array_values(array_unique($attachIds)));
                }
            }

            if ($keptVariantIds !== []) {
                ProductVariant::query()
                    ->where('product_id', $product->id)
                    ->whereNotIn('id', $keptVariantIds)
                    ->delete();
            }
        });
    }

    /**
     * Normalize option group inputs from either ColorSwatch IDs (color_swatch / variant_image modes)
     * or plain TagsInput strings (pill mode).
     *
     * @param  array<int, array<string, mixed>>  $optionGroupsInput
     * @return array<int, array{code: string, name: string, display_type: string, values: array<int, array{code: string, name: string, color_swatch_id: int|null, color_hex: string|null, color_hexes: array<int, string>|null, swatch_image_path: string|null}>}>
     */
    private function normalizeOptionGroups(array $optionGroupsInput): array
    {
        $normalized = [];

        foreach ($optionGroupsInput as $group) {
            $groupName = trim((string) ($group['name'] ?? ''));
            if ($groupName === '') {
                continue;
            }

            $displayType = (string) ($group['display_type'] ?? 'pill');
            if (! in_array($displayType, ['pill', 'color_swatch', 'variant_image'], true)) {
                $displayType = 'pill';
            }

            $valueItems = [];
            $isColorMode = in_array($displayType, ['color_swatch', 'variant_image'], true);
            $swatchIds = is_array($group['color_swatch_ids'] ?? null)
                ? array_values(array_unique(array_filter(array_map('intval', $group['color_swatch_ids']))))
                : [];

            if ($isColorMode && $swatchIds !== []) {
                $swatches = ColorSwatch::query()->whereIn('id', $swatchIds)->get()->keyBy('id');
                foreach ($swatchIds as $sid) {
                    $swatch = $swatches->get($sid);
                    if ($swatch === null) {
                        continue;
                    }
                    $resolvedColors = $swatch->resolvedColors();
                    $valueItems[] = [
                        'code' => $swatch->code,
                        'name' => $swatch->name,
                        'color_swatch_id' => $swatch->id,
                        'color_hex' => $resolvedColors[0] ?? $swatch->hex,
                        'color_hexes' => $resolvedColors,
                        'swatch_image_path' => $swatch->image_path,
                    ];
                }
            } else {
                $rawValues = is_array($group['values'] ?? null) ? $group['values'] : [];
                $seen = [];
                foreach ($rawValues as $rawVal) {
                    $name = trim((string) $rawVal);
                    if ($name === '') {
                        continue;
                    }
                    $code = Str::slug($name);
                    if (isset($seen[$code])) {
                        continue;
                    }
                    $seen[$code] = true;

                    // Opportunistically attach master swatch hex(es) if matching color name exists
                    $matchedSwatch = $isColorMode ? ColorSwatch::query()->where('code', $code)->first() : null;
                    $resolvedColors = $matchedSwatch?->resolvedColors();

                    $valueItems[] = [
                        'code' => $code,
                        'name' => $name,
                        'color_swatch_id' => $matchedSwatch?->id,
                        'color_hex' => $resolvedColors[0] ?? $matchedSwatch?->hex,
                        'color_hexes' => $resolvedColors,
                        'swatch_image_path' => $matchedSwatch?->image_path,
                    ];
                }
            }

            if ($valueItems !== []) {
                $normalized[] = [
                    'code' => Str::slug($groupName),
                    'name' => $groupName,
                    'display_type' => $displayType,
                    'values' => $valueItems,
                ];
            }
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function syncSimpleProduct(Product $product, array $state): void
    {
        $existing = $product->variants()->orderBy('id')->first();
        $rawSku = trim((string) ($state['simple_sku'] ?? ''));
        $sku = $this->resolveUniqueSku(
            $rawSku !== '' ? $rawSku : strtoupper(Str::slug($product->slug)).'-DEF',
            $existing?->id,
        );

        $enName = (string) ($product->getTranslation('name', 'en') ?: $product->getTranslation('name', 'id') ?: 'Default');
        $idName = (string) ($product->getTranslation('name', 'id') ?: $enName);

        $submittedStock = max(0, (int) ($state['simple_stock'] ?? 0));
        $originalStock = isset($state['simple_original_stock']) && is_numeric($state['simple_original_stock'])
            ? (int) $state['simple_original_stock']
            : null;
        $trackInventory = array_key_exists('simple_track_inventory', $state) ? (bool) $state['simple_track_inventory'] : true;
        $lowStockThreshold = max(0, (int) ($state['simple_low_stock_threshold'] ?? 5));

        $simplePrice = max(0, (int) ($state['simple_price'] ?? 0));
        $rawSimpleCompare = $state['simple_compare_at_price'] ?? null;
        $simpleCompareAt = is_numeric($rawSimpleCompare) && (int) $rawSimpleCompare > $simplePrice
            ? (int) $rawSimpleCompare
            : null;

        $payload = [
            'product_id' => $product->id,
            'sku' => $sku,
            'price' => $simplePrice,
            'compare_at_price' => $simpleCompareAt,
            'track_inventory' => $trackInventory,
            'low_stock_threshold' => $lowStockThreshold,
            'is_enabled' => true,
        ];

        if ($existing === null || ! $this->hasFilledTranslation($existing, 'name')) {
            $payload['name'] = ['en' => $enName, 'id' => $idName];
        }

        if ($existing !== null) {
            $existing->update($payload);
            if ($originalStock === null || $submittedStock !== $originalStock) {
                $this->inventoryService->setStock(
                    variant: $existing,
                    targetStock: $submittedStock,
                    reason: 'Penyesuaian stok dari halaman Edit Produk',
                );
            }
            $keepId = $existing->id;
        } else {
            $created = ProductVariant::query()->create([
                ...$payload,
                'stock_on_hand' => $submittedStock,
            ]);
            $this->inventoryService->recordInitial($created, $submittedStock);
            $keepId = $created->id;
        }

        ProductVariant::query()
            ->where('product_id', $product->id)
            ->where('id', '!=', $keepId)
            ->delete();

        OptionGroup::query()->where('product_id', $product->id)->delete();
    }

    /**
     * @param  array<int, array{code: string, name: string, display_type: string, values: array<int, array{code: string, name: string, color_swatch_id: int|null, color_hex: string|null, color_hexes: array<int, string>|null, swatch_image_path: string|null}>}>  $groups
     * @return array<int, array<int, array{group_code: string, group_name: string, value_code: string, value_name: string}>>
     */
    private function cartesian(array $groups): array
    {
        $result = [[]];

        foreach ($groups as $group) {
            $next = [];
            foreach ($result as $existing) {
                foreach ($group['values'] as $value) {
                    $next[] = [
                        ...$existing,
                        [
                            'group_code' => $group['code'],
                            'group_name' => $group['name'],
                            'value_code' => $value['code'],
                            'value_name' => $value['name'],
                        ],
                    ];
                }
            }
            $result = $next;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $colorCodes
     * @return array<int, string>
     */
    private function rowColorKeys(array $row, array $colorCodes): array
    {
        $keys = [];

        foreach ((array) ($row['option_pairs'] ?? []) as $pair) {
            if (! is_array($pair)) {
                continue;
            }

            $groupCode = (string) ($pair['group_code'] ?? '');
            if (in_array($groupCode, $colorCodes, true)) {
                $keys[] = "{$groupCode}:".((string) ($pair['value_code'] ?? ''));
            }
        }

        return array_values(array_unique($keys));
    }

    private function normalizeAssetId(mixed $assetId): ?int
    {
        if (! is_numeric($assetId)) {
            return null;
        }

        $id = (int) $assetId;

        return $id > 0 ? $id : null;
    }

    private function normalizeImagePath(mixed $imagePath): ?string
    {
        if (is_array($imagePath)) {
            $imagePath = reset($imagePath) ?: null;
        }

        return is_string($imagePath) && trim($imagePath) !== '' ? trim($imagePath) : null;
    }

    /**
     * Fresh Livewire uploads are not stored yet, so they must not be copied to other rows.
     */
    private function isPendingUpload(mixed $imagePath): bool
    {
        foreach (Arr::wrap($imagePath) as $file) {
            if (! is_string($file) && $file !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build localised variant names that preserve the product name prefix before option labels.
     *
     * @return array{en: string, id: string}
     */
    private function buildVariantName(Product $product, string $label): array
    {
        $enProductName = trim((string) ($product->getTranslation('name', 'en') ?: $product->getTranslation('name', 'id')));
        $idProductName = trim((string) ($product->getTranslation('name', 'id') ?: $enProductName));
        $optionText = trim(preg_replace('/\s*\/\s*/', ' ', $label) ?? $label);

        if ($optionText === '' || strcasecmp($optionText, 'Default') === 0) {
            return [
                'en' => $enProductName !== '' ? $enProductName : 'Default',
                'id' => $idProductName !== '' ? $idProductName : 'Default',
            ];
        }

        $prefix = static function (string $productName, string $suffix): string {
            if ($productName === '' || Str::startsWith(Str::lower($suffix), Str::lower($productName))) {
                return $suffix;
            }

            return "{$productName} {$suffix}";
        };

        return [
            'en' => $prefix($enProductName, $optionText),
            'id' => $prefix($idProductName, $optionText),
        ];
    }

    private function hasFilledTranslation(ProductVariant $variant, string $attribute): bool
    {
        return trim((string) $variant->getTranslation($attribute, 'en')) !== ''
            || trim((string) $variant->getTranslation($attribute, 'id')) !== '';
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $rows
     * @return array<string, bool>
     */
    private function collectReferencedRowPairs(array $rows): array
    {
        $referenced = [];

        foreach ($rows as $row) {
            foreach ((array) ($row['option_pairs'] ?? []) as $pair) {
                if (! is_array($pair)) {
                    continue;
                }

                $groupCode = (string) ($pair['group_code'] ?? '');
                $valueCode = (string) ($pair['value_code'] ?? '');
                if ($valueCode !== '') {
                    $referenced["{$groupCode}:{$valueCode}"] = true;
                }
            }
        }

        return $referenced;
    }

    /**
     * @param  Collection<int, OptionGroup>  $existingGroups
     * @param  array<int, int>  $excludeIds
     */
    private function findMatchingOptionGroup(Collection $existingGroups, string $targetCode, array $excludeIds): ?OptionGroup
    {
        foreach ($existingGroups as $group) {
            if (! in_array($group->id, $excludeIds, true) && $group->code === $targetCode) {
                return $group;
            }
        }

        foreach ($existingGroups as $group) {
            if (in_array($group->id, $excludeIds, true)) {
                continue;
            }

            $existingName = (string) ($group->getTranslation('name', 'en') ?: $group->getTranslation('name', 'id'));
            if ($existingName !== '' && Str::slug($existingName) === $targetCode) {
                return $group;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, OptionValue>  $existingValues
     * @param  array{code: string, name: string, color_swatch_id: int|null, color_hex: string|null, color_hexes: array<int, string>|null, swatch_image_path: string|null}  $valItem
     * @param  array<int, int>  $excludeIds
     */
    private function findMatchingOptionValue(Collection $existingValues, array $valItem, array $excludeIds): ?OptionValue
    {
        $swatchId = $valItem['color_swatch_id'];

        if ($swatchId !== null) {
            foreach ($existingValues as $value) {
                if (! in_array($value->id, $excludeIds, true) && $value->color_swatch_id === $swatchId) {
                    return $value;
                }
            }
        }

        foreach ($existingValues as $value) {
            if (! in_array($value->id, $excludeIds, true) && $value->code === $valItem['code']) {
                return $value;
            }
        }

        $targetSlug = Str::slug($valItem['name']);
        if ($targetSlug !== '') {
            foreach ($existingValues as $value) {
                if (in_array($value->id, $excludeIds, true)) {
                    continue;
                }

                $existingName = (string) ($value->getTranslation('name', 'en') ?: $value->getTranslation('name', 'id'));
                if ($existingName !== '' && Str::slug($existingName) === $targetSlug) {
                    return $value;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, int>  $valueLookup
     * @param  array<int, string>  $groupCodes
     * @param  array<int, string>  $valueCodes
     */
    private function registerOptionValueLookup(array &$valueLookup, int $valueId, array $groupCodes, array $valueCodes): void
    {
        foreach (array_unique($groupCodes) as $groupCode) {
            foreach (array_unique($valueCodes) as $valueCode) {
                if ($valueCode !== '') {
                    $valueLookup["{$groupCode}:{$valueCode}"] = $valueId;
                }
            }
        }
    }

    /**
     * @param  array<string, bool>  $referencedRowPairs
     * @param  array<int, string>  $groupCodes
     */
    private function isValueReferencedInRows(array $referencedRowPairs, array $groupCodes, string $valueCode): bool
    {
        if ($valueCode === '') {
            return false;
        }

        foreach (array_unique($groupCodes) as $groupCode) {
            if (isset($referencedRowPairs["{$groupCode}:{$valueCode}"])) {
                return true;
            }
        }

        return false;
    }

    private function resolveUniqueSku(string $baseSku, ?int $ignoreVariantId = null): string
    {
        $candidate = $baseSku;
        $counter = 1;

        while (
            ProductVariant::withTrashed()
                ->where('sku', $candidate)
                ->when($ignoreVariantId !== null, static fn ($q) => $q->where('id', '!=', $ignoreVariantId))
                ->exists()
        ) {
            $counter++;
            $candidate = "{$baseSku}-{$counter}";
        }

        return $candidate;
    }
}
