<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class VendureMigratedDataSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/data/vendure_snapshot.json');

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

            $facetMap = [];
            foreach ($data['facets'] ?? [] as $row) {
                $oldId = $row['id'] ?? null;
                $vendureId = (string) ($row['vendure_id'] ?? '');
                if ($vendureId === '') {
                    continue;
                }

                $payload = $this->onlyExistingColumns('facets', $row, ['id', 'vendure_id']);
                DB::table('facets')->updateOrInsert(['vendure_id' => $vendureId], $payload);
                $newId = DB::table('facets')->where('vendure_id', $vendureId)->value('id');

                if ($oldId !== null && $newId !== null) {
                    $facetMap[(int) $oldId] = (int) $newId;
                }
            }

            $facetValueMap = [];
            foreach ($data['facet_values'] ?? [] as $row) {
                $oldId = $row['id'] ?? null;
                $vendureId = (string) ($row['vendure_id'] ?? '');
                if ($vendureId === '') {
                    continue;
                }

                $payload = $this->onlyExistingColumns('facet_values', $row, ['id', 'vendure_id']);
                $newFacetId = $facetMap[(int) ($payload['facet_id'] ?? 0)] ?? null;
                if ($newFacetId === null) {
                    Log::warning('Skipping facet value without parent facet in snapshot.', [
                        'vendure_id' => $vendureId,
                    ]);

                    continue;
                }
                $payload['facet_id'] = $newFacetId;

                DB::table('facet_values')->updateOrInsert(['vendure_id' => $vendureId], $payload);
                $newId = DB::table('facet_values')->where('vendure_id', $vendureId)->value('id');

                if ($oldId !== null && $newId !== null) {
                    $facetValueMap[(int) $oldId] = (int) $newId;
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
        });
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
