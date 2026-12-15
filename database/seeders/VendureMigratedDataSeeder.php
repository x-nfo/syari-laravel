<?php

namespace Database\Seeders;

use App\Enums\StockMovementType;
use App\Models\ProductVariant;
use App\Services\InventoryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class VendureMigratedDataSeeder extends Seeder
{
    public function run(?string $snapshotPath = null): void
    {
        $path = $snapshotPath ?? database_path('seeders/data/vendure_snapshot.json');

        if (! File::exists($path)) {
            throw new RuntimeException("Snapshot file not found at [{$path}].");
        }

        /** @var array<string, list<array<string, mixed>>> $data */
        $data = json_decode((string) File::get($path), true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($data): void {
            $assetMap = [];
            foreach ($data['assets'] ?? [] as $row) {
                $oldId = $row['id'] ?? null;
                $vendureId = (string) ($row['vendure_id'] ?? '');
                if ($vendureId === '') {
                    continue;
                }

                $payload = $this->onlyExistingColumns('assets', $row, ['id', 'vendure_id']);
                DB::table('assets')->updateOrInsert(['vendure_id' => $vendureId], $payload);
                $newId = DB::table('assets')->where('vendure_id', $vendureId)->value('id');

                if ($oldId !== null && $newId !== null) {
                    $assetMap[(int) $oldId] = (int) $newId;
                }
            }

            $collectionMap = [];
            $parentQueue = [];
            foreach ($data['collections'] ?? [] as $row) {
                $oldId = $row['id'] ?? null;
                $vendureId = (string) ($row['vendure_id'] ?? '');
                if ($vendureId === '') {
                    continue;
                }

                $payload = $this->onlyExistingColumns('collections', $row, ['id', 'vendure_id', 'parent_id']);
                if (isset($payload['featured_asset_id'])) {
                    $payload['featured_asset_id'] = $assetMap[(int) $payload['featured_asset_id']] ?? null;
                }

                DB::table('collections')->updateOrInsert(['vendure_id' => $vendureId], $payload);
                $newId = DB::table('collections')->where('vendure_id', $vendureId)->value('id');

                if ($oldId !== null && $newId !== null) {
                    $collectionMap[(int) $oldId] = (int) $newId;
                    if (! empty($row['parent_id'])) {
                        $parentQueue[(int) $newId] = (int) $row['parent_id'];
                    }
                }
            }

            foreach ($parentQueue as $childNewId => $oldParentId) {
                if (isset($collectionMap[$oldParentId])) {
                    DB::table('collections')
                        ->where('id', $childNewId)
                        ->update(['parent_id' => $collectionMap[$oldParentId]]);
                }
            }

            $productMap = [];
            foreach ($data['products'] ?? [] as $row) {
                $oldId = $row['id'] ?? null;
                $vendureId = (string) ($row['vendure_id'] ?? '');
                if ($vendureId === '') {
                    continue;
                }

                $payload = $this->onlyExistingColumns('products', $row, ['id', 'vendure_id']);
                if (isset($payload['featured_asset_id'])) {
                    $payload['featured_asset_id'] = $assetMap[(int) $payload['featured_asset_id']] ?? null;
                }
                if (isset($payload['image_asset_id'])) {
                    $payload['image_asset_id'] = $assetMap[(int) $payload['image_asset_id']] ?? null;
                }

                DB::table('products')->updateOrInsert(['vendure_id' => $vendureId], $payload);
                $newId = DB::table('products')->where('vendure_id', $vendureId)->value('id');

                if ($oldId !== null && $newId !== null) {
                    $productMap[(int) $oldId] = (int) $newId;
                }
            }

            $variantMap = [];
            foreach ($data['product_variants'] ?? [] as $row) {
                $oldId = $row['id'] ?? null;
                $vendureId = (string) ($row['vendure_id'] ?? '');
                if ($vendureId === '') {
                    continue;
                }

                $payload = $this->onlyExistingColumns('product_variants', $row, ['id', 'vendure_id']);
                if (isset($payload['product_id'])) {
                    $payload['product_id'] = $productMap[(int) $payload['product_id']] ?? null;
                }
                if (isset($payload['featured_asset_id'])) {
                    $payload['featured_asset_id'] = $assetMap[(int) $payload['featured_asset_id']] ?? null;
                }
                if (isset($payload['image_asset_id'])) {
                    $payload['image_asset_id'] = $assetMap[(int) $payload['image_asset_id']] ?? null;
                }

                DB::table('product_variants')->updateOrInsert(['vendure_id' => $vendureId], $payload);
                $newId = DB::table('product_variants')->where('vendure_id', $vendureId)->value('id');

                if ($oldId !== null && $newId !== null) {
                    $variantMap[(int) $oldId] = (int) $newId;
                }

                $variant = is_numeric($newId) ? ProductVariant::query()->find((int) $newId) : null;
                if ($variant !== null && $variant->track_inventory && $variant->stock_on_hand > 0 && empty($data['stock_movements'])) {
                    $hasInitial = DB::table('stock_movements')
                        ->where('product_variant_id', $variant->id)
                        ->where('type', StockMovementType::Initial->value)
                        ->exists();

                    if (! $hasInitial) {
                        app(InventoryService::class)->recordInitial($variant, $variant->stock_on_hand);
                    }
                }
            }

            $swatchMap = [];
            foreach ($data['color_swatches'] ?? [] as $row) {
                $oldId = $row['id'] ?? null;
                $code = trim((string) ($row['code'] ?? ''));
                if ($code === '') {
                    continue;
                }

                $payload = $this->onlyExistingColumns('color_swatches', $row, ['id', 'code']);
                DB::table('color_swatches')->updateOrInsert(['code' => $code], $payload);
                $newId = DB::table('color_swatches')->where('code', $code)->value('id');

                if ($oldId !== null && $newId !== null) {
                    $swatchMap[(int) $oldId] = (int) $newId;
                }
            }

            $optionGroupMap = [];
            foreach ($data['option_groups'] ?? [] as $row) {
                $oldId = $row['id'] ?? null;
                $vendureId = (string) ($row['vendure_id'] ?? '');
                $newProductId = $productMap[(int) ($row['product_id'] ?? 0)] ?? null;
                if ($vendureId === '' || $newProductId === null) {
                    continue;
                }

                $payload = $this->onlyExistingColumns('option_groups', $row, ['id', 'vendure_id']);
                $payload['product_id'] = $newProductId;

                DB::table('option_groups')->updateOrInsert(['vendure_id' => $vendureId], $payload);
                $newId = DB::table('option_groups')->where('vendure_id', $vendureId)->value('id');

                if ($oldId !== null && $newId !== null) {
                    $optionGroupMap[(int) $oldId] = (int) $newId;
                }
            }

            $optionValueMap = [];
            $groupSwatchValueMap = [];
            foreach ($data['option_values'] ?? [] as $row) {
                $oldId = $row['id'] ?? null;
                $vendureId = (string) ($row['vendure_id'] ?? '');
                $newGroupId = $optionGroupMap[(int) ($row['option_group_id'] ?? 0)] ?? null;
                if ($vendureId === '' || $newGroupId === null) {
                    continue;
                }

                $payload = $this->onlyExistingColumns('option_values', $row, ['id', 'vendure_id']);
                $payload['option_group_id'] = $newGroupId;
                $newSwatchId = null;
                if (isset($payload['color_swatch_id'])) {
                    $newSwatchId = $swatchMap[(int) $payload['color_swatch_id']] ?? null;
                    $payload['color_swatch_id'] = $newSwatchId;
                }

                if ($newSwatchId !== null && isset($groupSwatchValueMap[$newGroupId][$newSwatchId])) {
                    if ($oldId !== null) {
                        $optionValueMap[(int) $oldId] = $groupSwatchValueMap[$newGroupId][$newSwatchId];
                    }

                    continue;
                }

                DB::table('option_values')->updateOrInsert(['vendure_id' => $vendureId], $payload);
                $newId = DB::table('option_values')->where('vendure_id', $vendureId)->value('id');

                if ($oldId !== null && $newId !== null) {
                    $optionValueMap[(int) $oldId] = (int) $newId;
                }
                if ($newSwatchId !== null && $newId !== null) {
                    $groupSwatchValueMap[$newGroupId][$newSwatchId] = (int) $newId;
                }
            }

            if (Schema::hasTable('option_value_product_variant')) {
                foreach ($data['option_value_product_variant'] ?? [] as $row) {
                    $newOptionValueId = $optionValueMap[(int) ($row['option_value_id'] ?? 0)] ?? null;
                    $newVariantId = $variantMap[(int) ($row['product_variant_id'] ?? 0)] ?? null;
                    if ($newOptionValueId === null || $newVariantId === null) {
                        continue;
                    }

                    DB::table('option_value_product_variant')->insertOrIgnore([
                        'option_value_id' => $newOptionValueId,
                        'product_variant_id' => $newVariantId,
                    ]);
                }
            }

            if (Schema::hasTable('product_assets')) {
                foreach ($data['product_assets'] ?? [] as $row) {
                    $newProductId = $productMap[(int) ($row['product_id'] ?? 0)] ?? null;
                    $newAssetId = $assetMap[(int) ($row['asset_id'] ?? 0)] ?? null;
                    if ($newProductId === null || $newAssetId === null) {
                        continue;
                    }

                    DB::table('product_assets')->updateOrInsert(
                        [
                            'product_id' => $newProductId,
                            'asset_id' => $newAssetId,
                        ],
                        [
                            'sort_order' => (int) ($row['sort_order'] ?? 0),
                        ],
                    );
                }
            }

            if (Schema::hasTable('product_variant_assets')) {
                foreach ($data['product_variant_assets'] ?? [] as $row) {
                    $newVariantId = $variantMap[(int) ($row['product_variant_id'] ?? 0)] ?? null;
                    $newAssetId = $assetMap[(int) ($row['asset_id'] ?? 0)] ?? null;
                    if ($newVariantId === null || $newAssetId === null) {
                        continue;
                    }

                    DB::table('product_variant_assets')->updateOrInsert(
                        [
                            'product_variant_id' => $newVariantId,
                            'asset_id' => $newAssetId,
                        ],
                        [
                            'sort_order' => (int) ($row['sort_order'] ?? 0),
                        ],
                    );
                }
            }

            $promotionMap = [];
            foreach ($data['promotions'] ?? [] as $row) {
                $oldId = $row['id'] ?? null;
                $vendureId = (string) ($row['vendure_id'] ?? '');
                $code = isset($row['code']) ? trim((string) $row['code']) : '';
                if ($vendureId === '' && $code === '') {
                    continue;
                }

                $matchKey = $vendureId !== '' ? ['vendure_id' => $vendureId] : ['code' => $code];
                $payload = $this->onlyExistingColumns('promotions', $row, ['id', ...array_keys($matchKey)]);

                if (isset($payload['target_product_ids'])) {
                    $payload['target_product_ids'] = $this->remapJsonIds($payload['target_product_ids'], $productMap);
                }
                if (isset($payload['target_collection_ids'])) {
                    $payload['target_collection_ids'] = $this->remapJsonIds($payload['target_collection_ids'], $collectionMap);
                }

                DB::table('promotions')->updateOrInsert($matchKey, $payload);
                $newId = DB::table('promotions')->where($matchKey)->value('id');

                if ($oldId !== null && $newId !== null) {
                    $promotionMap[(int) $oldId] = (int) $newId;
                }
            }

            $userMap = [];
            foreach ($data['users'] ?? [] as $row) {
                $oldId = $row['id'] ?? null;
                $email = strtolower(trim((string) ($row['email'] ?? '')));
                if ($email === '') {
                    continue;
                }

                $payload = $this->onlyExistingColumns('users', $row, ['id', 'email']);
                DB::table('users')->updateOrInsert(['email' => $email], $payload);
                $newId = DB::table('users')->where('email', $email)->value('id');

                if ($oldId !== null && $newId !== null) {
                    $userMap[(int) $oldId] = (int) $newId;
                }
            }

            foreach ($data['addresses'] ?? [] as $row) {
                $newUserId = $userMap[(int) ($row['user_id'] ?? 0)] ?? null;
                if ($newUserId === null) {
                    continue;
                }

                $payload = $this->onlyExistingColumns('addresses', $row, ['id', 'user_id']);
                DB::table('addresses')->updateOrInsert(
                    [
                        'user_id' => $newUserId,
                        'street_line1' => $payload['street_line1'] ?? '',
                        'postal_code' => $payload['postal_code'] ?? null,
                    ],
                    $payload,
                );
            }

            foreach ($data['wishlist_items'] ?? [] as $row) {
                $newUserId = $userMap[(int) ($row['user_id'] ?? 0)] ?? null;
                $newVariantId = $variantMap[(int) ($row['product_variant_id'] ?? 0)] ?? null;
                if ($newUserId === null || $newVariantId === null) {
                    continue;
                }

                $payload = $this->onlyExistingColumns('wishlist_items', $row, ['id', 'user_id', 'product_variant_id']);
                $payload['user_id'] = $newUserId;
                $payload['product_variant_id'] = $newVariantId;

                DB::table('wishlist_items')->insertOrIgnore($payload);
            }

            $orderMap = [];
            foreach ($data['orders'] ?? [] as $row) {
                $oldId = $row['id'] ?? null;
                $vendureId = (string) ($row['vendure_id'] ?? '');
                if ($vendureId === '') {
                    continue;
                }

                $payload = $this->onlyExistingColumns('orders', $row, ['id', 'vendure_id']);
                if (isset($payload['user_id'])) {
                    $payload['user_id'] = $userMap[(int) $payload['user_id']] ?? null;
                }
                if (isset($payload['promotion_id'])) {
                    $payload['promotion_id'] = $promotionMap[(int) $payload['promotion_id']] ?? null;
                }

                DB::table('orders')->updateOrInsert(['vendure_id' => $vendureId], $payload);
                $newId = DB::table('orders')->where('vendure_id', $vendureId)->value('id');

                if ($oldId !== null && $newId !== null) {
                    $orderMap[(int) $oldId] = (int) $newId;
                }
            }

            foreach ($data['order_items'] ?? [] as $row) {
                $newOrderId = $orderMap[(int) ($row['order_id'] ?? 0)] ?? null;
                if ($newOrderId === null) {
                    continue;
                }

                $payload = $this->onlyExistingColumns('order_items', $row, ['id']);
                $payload['order_id'] = $newOrderId;
                if (isset($payload['product_id'])) {
                    $payload['product_id'] = $productMap[(int) $payload['product_id']] ?? null;
                }
                if (isset($payload['product_variant_id'])) {
                    $payload['product_variant_id'] = $variantMap[(int) $payload['product_variant_id']] ?? null;
                }

                $exists = DB::table('order_items')
                    ->where('order_id', $newOrderId)
                    ->where('sku', $payload['sku'] ?? '')
                    ->where('product_name', $payload['product_name'] ?? '')
                    ->exists();

                if (! $exists) {
                    DB::table('order_items')->insert($payload);
                }
            }

            foreach ($data['order_status_histories'] ?? [] as $row) {
                $newOrderId = $orderMap[(int) ($row['order_id'] ?? 0)] ?? null;
                if ($newOrderId === null) {
                    continue;
                }

                $payload = $this->onlyExistingColumns('order_status_histories', $row, ['id']);
                $payload['order_id'] = $newOrderId;

                $exists = DB::table('order_status_histories')
                    ->where('order_id', $newOrderId)
                    ->where('to_state', $payload['to_state'] ?? '')
                    ->exists();

                if (! $exists) {
                    DB::table('order_status_histories')->insert($payload);
                }
            }

            foreach ($data['order_promotions'] ?? [] as $row) {
                $newOrderId = $orderMap[(int) ($row['order_id'] ?? 0)] ?? null;
                if ($newOrderId === null) {
                    continue;
                }

                $payload = $this->onlyExistingColumns('order_promotions', $row, ['id']);
                $payload['order_id'] = $newOrderId;
                if (isset($payload['promotion_id'])) {
                    $payload['promotion_id'] = $promotionMap[(int) $payload['promotion_id']] ?? null;
                }

                $exists = DB::table('order_promotions')
                    ->where('order_id', $newOrderId)
                    ->where('name', $payload['name'] ?? '')
                    ->where('bucket', $payload['bucket'] ?? '')
                    ->exists();

                if (! $exists) {
                    DB::table('order_promotions')->insert($payload);
                }
            }

            foreach ($data['stock_movements'] ?? [] as $row) {
                $newVariantId = $variantMap[(int) ($row['product_variant_id'] ?? 0)] ?? null;
                if ($newVariantId === null) {
                    continue;
                }

                $payload = $this->onlyExistingColumns('stock_movements', $row, ['id']);
                $payload['product_variant_id'] = $newVariantId;
                if (isset($payload['user_id'])) {
                    $payload['user_id'] = $userMap[(int) $payload['user_id']] ?? null;
                }

                $exists = DB::table('stock_movements')
                    ->where('product_variant_id', $newVariantId)
                    ->where('type', $payload['type'] ?? '')
                    ->where('quantity_delta', $payload['quantity_delta'] ?? 0)
                    ->where('created_at', $payload['created_at'] ?? null)
                    ->exists();

                if (! $exists) {
                    DB::table('stock_movements')->insert($payload);
                }
            }
        });
    }

    /**
     * @param  array<int, int>  $idMap
     */
    private function remapJsonIds(mixed $raw, array $idMap): ?string
    {
        $ids = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
        if (! is_array($ids)) {
            return null;
        }

        $remapped = [];
        foreach ($ids as $oldId) {
            $newId = $idMap[(int) $oldId] ?? null;
            if ($newId !== null) {
                $remapped[] = $newId;
            }
        }

        return json_encode(array_values(array_unique($remapped)), JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $exclude
     * @return array<string, mixed>
     */
    private function onlyExistingColumns(string $table, array $row, array $exclude = []): array
    {
        if (! Schema::hasTable($table)) {
            return [];
        }

        $columns = array_flip(Schema::getColumnListing($table));
        $filtered = [];

        foreach ($row as $key => $value) {
            if (in_array($key, $exclude, true)) {
                continue;
            }
            if (isset($columns[$key])) {
                $filtered[$key] = $value;
            }
        }

        return $filtered;
    }
}
