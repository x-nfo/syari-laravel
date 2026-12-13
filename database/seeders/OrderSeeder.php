<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class OrderSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/data/orders_snapshot.json');

        if (! File::exists($path)) {
            throw new RuntimeException("Order snapshot file not found at [{$path}].");
        }

        /** @var array{
         *     orders?: list<array<string, mixed>>,
         *     order_items?: list<array<string, mixed>>,
         *     order_promotions?: list<array<string, mixed>>,
         *     order_status_histories?: list<array<string, mixed>>
         * } $data
         */
        $data = json_decode((string) File::get($path), true, 512, JSON_THROW_ON_ERROR);

        $orderColumns = array_flip(Schema::getColumnListing('orders'));
        $itemColumns = array_flip(Schema::getColumnListing('order_items'));
        $promotionColumns = array_flip(Schema::getColumnListing('order_promotions'));
        $historyColumns = array_flip(Schema::getColumnListing('order_status_histories'));

        $userIdsByEmail = DB::table('users')->pluck('id', 'email');
        $productIdsBySlug = DB::table('products')->pluck('id', 'slug');
        $variantIdsBySku = DB::table('product_variants')->pluck('id', 'sku');
        $promotionIdsByCode = DB::table('promotions')->whereNotNull('code')->pluck('id', 'code');

        DB::transaction(function () use (
            $data,
            $orderColumns,
            $itemColumns,
            $promotionColumns,
            $historyColumns,
            $userIdsByEmail,
            $productIdsBySlug,
            $variantIdsBySku,
            $promotionIdsByCode,
        ): void {
            $orderIdMap = [];
            $orderCount = 0;
            $itemCount = 0;
            $promotionCount = 0;
            $historyCount = 0;

            foreach ($data['orders'] ?? [] as $row) {
                $code = (string) ($row['code'] ?? '');
                if ($code === '') {
                    continue;
                }

                $oldId = $row['id'] ?? null;
                $userEmail = $row['user_email'] ?? null;
                $couponCode = $row['coupon_code'] ?? null;

                $payload = array_intersect_key($row, $orderColumns);
                unset($payload['id'], $payload['code']);

                if ($userEmail !== null && isset($userIdsByEmail[$userEmail])) {
                    $payload['user_id'] = (int) $userIdsByEmail[$userEmail];
                } elseif (! isset($row['user_id']) || ! DB::table('users')->where('id', $row['user_id'])->exists()) {
                    $payload['user_id'] = null;
                }

                if ($couponCode !== null && isset($promotionIdsByCode[$couponCode])) {
                    $payload['promotion_id'] = (int) $promotionIdsByCode[$couponCode];
                } elseif (isset($payload['promotion_id']) && ! DB::table('promotions')->where('id', $payload['promotion_id'])->exists()) {
                    $payload['promotion_id'] = null;
                }

                DB::table('orders')->updateOrInsert(['code' => $code], $payload);

                $newId = DB::table('orders')->where('code', $code)->value('id');
                if ($oldId !== null && $newId !== null) {
                    $orderIdMap[(int) $oldId] = (int) $newId;
                }

                $orderCount++;
            }

            foreach ($data['order_items'] ?? [] as $row) {
                $oldOrderId = (int) ($row['order_id'] ?? 0);
                $newOrderId = $orderIdMap[$oldOrderId] ?? null;
                if ($newOrderId === null) {
                    continue;
                }

                $productSlug = $row['product_slug'] ?? null;
                $variantSku = $row['variant_sku'] ?? ($row['sku'] ?? null);

                $payload = array_intersect_key($row, $itemColumns);
                unset($payload['id'], $payload['order_id']);

                if ($productSlug !== null && isset($productIdsBySlug[$productSlug])) {
                    $payload['product_id'] = (int) $productIdsBySlug[$productSlug];
                } elseif (isset($payload['product_id']) && ! DB::table('products')->where('id', $payload['product_id'])->exists()) {
                    $payload['product_id'] = null;
                }

                if ($variantSku !== null && isset($variantIdsBySku[$variantSku])) {
                    $payload['product_variant_id'] = (int) $variantIdsBySku[$variantSku];
                } elseif (isset($payload['product_variant_id']) && ! DB::table('product_variants')->where('id', $payload['product_variant_id'])->exists()) {
                    $payload['product_variant_id'] = null;
                }

                DB::table('order_items')->updateOrInsert(
                    [
                        'order_id' => $newOrderId,
                        'sku' => (string) ($row['sku'] ?? ''),
                    ],
                    $payload,
                );

                $itemCount++;
            }

            foreach ($data['order_promotions'] ?? [] as $row) {
                $oldOrderId = (int) ($row['order_id'] ?? 0);
                $newOrderId = $orderIdMap[$oldOrderId] ?? null;
                if ($newOrderId === null) {
                    continue;
                }

                $promoCode = $row['code'] ?? null;
                $payload = array_intersect_key($row, $promotionColumns);
                unset($payload['id'], $payload['order_id']);

                if ($promoCode !== null && isset($promotionIdsByCode[$promoCode])) {
                    $payload['promotion_id'] = (int) $promotionIdsByCode[$promoCode];
                } elseif (isset($payload['promotion_id']) && ! DB::table('promotions')->where('id', $payload['promotion_id'])->exists()) {
                    $payload['promotion_id'] = null;
                }

                DB::table('order_promotions')->updateOrInsert(
                    [
                        'order_id' => $newOrderId,
                        'code' => $promoCode,
                        'name' => (string) ($row['name'] ?? ''),
                    ],
                    $payload,
                );

                $promotionCount++;
            }

            foreach ($data['order_status_histories'] ?? [] as $row) {
                $oldOrderId = (int) ($row['order_id'] ?? 0);
                $newOrderId = $orderIdMap[$oldOrderId] ?? null;
                if ($newOrderId === null) {
                    continue;
                }

                $actorEmail = $row['actor_email'] ?? null;
                $payload = array_intersect_key($row, $historyColumns);
                unset($payload['id'], $payload['order_id']);

                if ($actorEmail !== null && isset($userIdsByEmail[$actorEmail])) {
                    $payload['actor_id'] = (int) $userIdsByEmail[$actorEmail];
                } elseif (isset($payload['actor_id']) && ! DB::table('users')->where('id', $payload['actor_id'])->exists()) {
                    $payload['actor_id'] = null;
                }

                DB::table('order_status_histories')->updateOrInsert(
                    [
                        'order_id' => $newOrderId,
                        'to_state' => (string) ($row['to_state'] ?? ''),
                        'created_at' => $row['created_at'] ?? null,
                    ],
                    $payload,
                );

                $historyCount++;
            }

            $this->command?->info(
                "Seeded {$orderCount} orders, {$itemCount} items, {$promotionCount} promotions, {$historyCount} status histories."
            );
        });
    }
}
