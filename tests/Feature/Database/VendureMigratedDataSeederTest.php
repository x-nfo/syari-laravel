<?php

use App\Enums\StockMovementType;
use App\Models\ColorSwatch;
use App\Models\OptionGroup;
use App\Models\OptionValue;
use App\Models\Order;
use App\Models\OrderPromotion;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\StockMovement;
use Database\Seeders\VendureMigratedDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

it('seeds color swatches, option groups, promotions, order discounts, and initial stock movements idempotently', function (): void {
    $snapshot = [
        'assets' => [
            ['id' => 10, 'vendure_id' => '1', 'name' => 'cover.webp', 'type' => 'IMAGE', 'mime_type' => 'image/webp', 'width' => 800, 'height' => 1000, 'file_size' => 1024, 'source_path' => 'source/aa/cover.webp', 'preview_path' => 'preview/aa/cover.webp', 'disk' => 'r2', 'alt_text' => json_encode(['id' => 'cover', 'en' => 'cover'])],
        ],
        'collections' => [],
        'facets' => [
            ['id' => 10, 'vendure_id' => '1', 'code' => 'category', 'name' => json_encode(['id' => 'Kategori', 'en' => 'Category']), 'is_private' => false],
        ],
        'facet_values' => [
            ['id' => 20, 'vendure_id' => '2', 'facet_id' => 10, 'code' => 'abaya', 'name' => json_encode(['id' => 'Abaya', 'en' => 'Abaya'])],
        ],
        'products' => [
            ['id' => 30, 'vendure_id' => '3', 'slug' => 'safa', 'name' => json_encode(['id' => 'Safa', 'en' => 'Safa']), 'description' => json_encode(['id' => '', 'en' => '']), 'featured_asset_id' => 10, 'image_asset_id' => 10, 'is_enabled' => true],
        ],
        'product_variants' => [
            ['id' => 40, 'vendure_id' => '4', 'product_id' => 30, 'sku' => 'SAFA-DUSTY', 'name' => json_encode(['id' => 'Dusty Pink', 'en' => 'Dusty Pink']), 'price' => 500000, 'stock_on_hand' => 7, 'track_inventory' => true, 'featured_asset_id' => 10, 'image_asset_id' => 10, 'is_enabled' => true],
        ],
        'color_swatches' => [
            ['id' => 50, 'code' => 'dusty-pink', 'name' => 'Dusty Pink', 'hex' => '#D9A7A7', 'colors' => json_encode(['#D9A7A7', '#C88D8D']), 'sort_order' => 1],
        ],
        'option_groups' => [
            ['id' => 60, 'vendure_id' => '6', 'product_id' => 30, 'code' => 'color', 'name' => json_encode(['id' => 'Warna', 'en' => 'Color']), 'display_type' => 'color_swatch'],
        ],
        'option_values' => [
            ['id' => 70, 'vendure_id' => '7', 'option_group_id' => 60, 'code' => '#d9a7a7/#c88d8d', 'name' => json_encode(['id' => 'Dusty Pink', 'en' => 'Dusty Pink']), 'color_hex' => '#D9A7A7', 'color_hexes' => json_encode(['#D9A7A7', '#C88D8D']), 'color_swatch_id' => 50],
        ],
        'option_value_product_variant' => [
            ['option_value_id' => 70, 'product_variant_id' => 40],
        ],
        'promotions' => [
            ['id' => 80, 'vendure_id' => '8', 'code' => 'RAYA10', 'name' => 'Raya 50k', 'description' => 'Diskon Raya', 'type' => 'fixed_order', 'discount_value' => 50000, 'min_order_amount' => 200000, 'target_product_ids' => json_encode([30]), 'target_facet_value_ids' => json_encode([20]), 'usage_limit' => 100, 'usage_count' => 1, 'is_active' => true, 'is_cleaned_up' => true],
        ],
        'users' => [
            ['id' => 90, 'name' => 'Buyer', 'email' => 'buyer@example.com', 'password' => '$2y$10$abcdefghijklmnopqrstuv', 'role' => 'customer'],
        ],
        'addresses' => [
            ['id' => 95, 'user_id' => 90, 'full_name' => 'Buyer', 'phone' => '08123456789', 'street_line1' => 'Jl. Kemang No. 1', 'city' => 'Jakarta Selatan', 'province' => 'DKI Jakarta', 'postal_code' => '12730', 'country_code' => 'ID', 'is_default_shipping' => true, 'is_default_billing' => true],
        ],
        'wishlist_items' => [
            ['id' => 96, 'user_id' => 90, 'product_variant_id' => 40],
        ],
        'orders' => [
            ['id' => 100, 'vendure_id' => '10', 'code' => 'KRM-100', 'user_id' => 90, 'customer_email' => 'buyer@example.com', 'customer_name' => 'Buyer', 'state' => 'delivered', 'shipping_address' => json_encode([]), 'subtotal' => 500000, 'discount_total' => 50000, 'shipping_total' => 10000, 'grand_total' => 460000, 'coupon_code' => 'RAYA10', 'promotion_id' => 80, 'payment_method' => 'bank_transfer'],
        ],
        'order_items' => [
            ['id' => 110, 'order_id' => 100, 'product_id' => 30, 'product_variant_id' => 40, 'product_name' => 'Safa', 'variant_name' => 'Dusty Pink', 'sku' => 'SAFA-DUSTY', 'unit_price' => 500000, 'discount_amount' => 50000, 'quantity' => 1, 'line_total' => 450000, 'weight' => 400],
        ],
        'order_promotions' => [
            ['id' => 120, 'order_id' => 100, 'promotion_id' => 80, 'code' => 'RAYA10', 'name' => 'Raya 50k', 'type' => 'fixed_order', 'bucket' => 'order', 'is_automatic' => false, 'discount_amount' => 50000],
        ],
        'order_status_histories' => [
            ['id' => 130, 'order_id' => 100, 'to_state' => 'delivered', 'actor_type' => 'system', 'note' => 'Migrated'],
        ],
    ];

    $tmpPath = storage_path('framework/testing/vendure_snapshot_test.json');
    File::ensureDirectoryExists(dirname($tmpPath));
    File::put($tmpPath, json_encode($snapshot, JSON_THROW_ON_ERROR));

    try {
        $seeder = new VendureMigratedDataSeeder;
        $seeder->run($tmpPath);
        $seeder->run($tmpPath);

        $product = Product::where('vendure_id', '3')->firstOrFail();
        $variant = ProductVariant::where('vendure_id', '4')->firstOrFail();
        $swatch = ColorSwatch::where('code', 'dusty-pink')->firstOrFail();
        $group = OptionGroup::where('vendure_id', '6')->firstOrFail();
        $optionValue = OptionValue::where('vendure_id', '7')->firstOrFail();
        $promotion = Promotion::where('vendure_id', '8')->firstOrFail();
        $order = Order::where('vendure_id', '10')->firstOrFail();

        expect($swatch->resolvedColors())->toBe(['#D9A7A7', '#C88D8D'])
            ->and($group->product_id)->toBe($product->id)
            ->and($optionValue->option_group_id)->toBe($group->id)
            ->and($optionValue->color_swatch_id)->toBe($swatch->id)
            ->and(DB::table('option_value_product_variant')->where('product_variant_id', $variant->id)->count())->toBe(1)
            ->and($promotion->target_product_ids)->toBe([$product->id])
            ->and($order->promotion_id)->toBe($promotion->id)
            ->and($order->discount_total)->toBe(50000)
            ->and(OrderPromotion::where('order_id', $order->id)->count())->toBe(1)
            ->and(StockMovement::where('product_variant_id', $variant->id)->where('type', StockMovementType::Initial)->count())->toBe(1)
            ->and(DB::table('addresses')->where('user_id', $order->user_id)->count())->toBe(1)
            ->and(DB::table('wishlist_items')->where('user_id', $order->user_id)->where('product_variant_id', $variant->id)->count())->toBe(1);
    } finally {
        File::delete($tmpPath);
    }
});
