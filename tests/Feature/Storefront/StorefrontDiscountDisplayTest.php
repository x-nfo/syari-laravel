<?php

use App\Enums\PromotionType;
use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\User;
use App\Models\WishlistItem;
use App\Services\ProductVariantSyncService;

test('storefront exposes compare_at_price strikethrough pricing across home, collection, search, product, wishlist, cart, and checkout', function (): void {
    $collection = Collection::query()->create([
        'slug' => 'sale-collection',
        'name' => ['id' => 'Koleksi Diskon', 'en' => 'Sale Collection'],
        'is_active' => true,
    ]);

    $product = Product::query()->create([
        'slug' => 'abaya-diskon-spesial',
        'name' => ['id' => 'Abaya Diskon Spesial', 'en' => 'Special Discount Abaya'],
        'is_enabled' => true,
        'is_featured' => true,
    ]);
    $product->collections()->attach($collection->id);

    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'DSC-001',
        'name' => ['id' => 'Hitam / M', 'en' => 'Black / M'],
        'price' => 360000,
        'compare_at_price' => 450000,
        'stock_on_hand' => 10,
    ]);

    // Home
    $this->get('/id')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('featuredProducts.0.price', 360000)
            ->where('featuredProducts.0.original_price', 450000)
            ->where('featuredProducts.0.has_discount', true)
            ->where('featuredProducts.0.discount_percent', 20));

    // Collection
    $this->get('/id/collections/sale-collection')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('products.0.price', 360000)
            ->where('products.0.original_price', 450000)
            ->where('products.0.has_discount', true)
            ->where('products.0.discount_percent', 20));

    // Search
    $this->get('/id/search?q=diskon')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('products.0.price', 360000)
            ->where('products.0.original_price', 450000)
            ->where('products.0.has_discount', true)
            ->where('products.0.discount_percent', 20));

    // Product Detail Page
    $this->get('/id/products/abaya-diskon-spesial')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.variants.0.price', 360000)
            ->where('product.variants.0.compare_at_price', 450000)
            ->where('product.variants.0.original_price', 450000)
            ->where('product.variants.0.has_discount', true)
            ->where('product.variants.0.discount_percent', 20)
            ->where('product.variants.0.discount_amount', 90000));

    // Wishlist
    $user = User::factory()->create();
    WishlistItem::query()->create([
        'user_id' => $user->id,
        'product_variant_id' => $variant->id,
    ]);

    $this->actingAs($user)
        ->get('/id/account/wishlist')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('wishlist.0.price', 360000)
            ->where('wishlist.0.original_price', 450000)
            ->where('wishlist.0.has_discount', true)
            ->where('wishlist.0.discount_percent', 20));

    // Cart & Checkout
    $this->actingAs($user)->post('/api/cart/items', [
        'variant_id' => $variant->id,
        'quantity' => 2,
    ])->assertRedirect();

    $this->actingAs($user)
        ->get('/id/cart')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('cart.items.0.unit_price', 360000)
            ->where('cart.items.0.compare_at_price', 450000)
            ->where('cart.items.0.line_total', 720000));

    $this->actingAs($user)
        ->get('/id/checkout')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('cart.items.0.unit_price', 360000)
            ->where('cart.items.0.compare_at_price', 450000)
            ->where('cart.items.0.line_total', 720000));
});

test('automatic promotions compute strikethrough promo prices and targeted coupons expose promo badges without mutating unit price', function (): void {
    $ramadhanCollection = Collection::query()->create([
        'slug' => 'ramadhan-promo',
        'name' => ['id' => 'Ramadhan Promo', 'en' => 'Ramadhan Promo'],
        'is_active' => true,
    ]);

    $autoProduct = Product::query()->create([
        'slug' => 'gamis-auto-promo',
        'name' => ['id' => 'Gamis Auto Promo', 'en' => 'Auto Promo Gamis'],
        'is_enabled' => true,
        'is_featured' => true,
    ]);
    $autoProduct->collections()->attach($ramadhanCollection->id);

    $autoVariant = ProductVariant::query()->create([
        'product_id' => $autoProduct->id,
        'sku' => 'AUTO-001',
        'name' => ['id' => 'M', 'en' => 'M'],
        'price' => 500000,
        'stock_on_hand' => 15,
    ]);

    $couponProduct = Product::query()->create([
        'slug' => 'khimar-coupon-only',
        'name' => ['id' => 'Khimar Kupon', 'en' => 'Coupon Khimar'],
        'is_enabled' => true,
    ]);
    ProductVariant::query()->create([
        'product_id' => $couponProduct->id,
        'sku' => 'CPN-001',
        'name' => ['id' => 'All Size', 'en' => 'All Size'],
        'price' => 200000,
        'stock_on_hand' => 10,
    ]);

    // 1. Automatic 15% promo on ramadhan-promo collection (code = null)
    Promotion::query()->create([
        'code' => null,
        'name' => 'Ramadhan Flash 15%',
        'type' => PromotionType::SpecificProductsPercentage,
        'discount_value' => 15,
        'target_collection_ids' => [$ramadhanCollection->id],
        'is_active' => true,
    ]);

    // 2. Targeted coupon promo for khimar-coupon-only
    Promotion::query()->create([
        'code' => 'KHIMAR25K',
        'name' => 'Potongan Khimar 25rb',
        'type' => PromotionType::SpecificProductsFixedItem,
        'discount_value' => 25000,
        'target_product_ids' => [$couponProduct->id],
        'is_active' => true,
    ]);

    // 3. Private store-wide coupon (should NOT leak on product detail page)
    Promotion::query()->create([
        'code' => 'PRIVATEVIP',
        'name' => 'VIP Secret',
        'type' => PromotionType::FixedOrder,
        'discount_value' => 100000,
        'is_active' => true,
    ]);

    // Auto-discounted product shows Rp 425.000 (strikethrough Rp 500.000, -15%, label "Ramadhan Flash 15%")
    $this->get('/id/collections/ramadhan-promo')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('products.0.price', 425000)
            ->where('products.0.original_price', 500000)
            ->where('products.0.has_discount', true)
            ->where('products.0.discount_percent', 15)
            ->where('products.0.promo_label', 'Ramadhan Flash 15%'));

    $this->get('/id/products/gamis-auto-promo')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.variants.0.price', 425000)
            ->where('product.variants.0.base_price', 500000)
            ->where('product.variants.0.original_price', 500000)
            ->where('product.variants.0.has_discount', true)
            ->where('product.variants.0.discount_percent', 15)
            ->where('product.variants.0.applied_auto_promo.name', 'Ramadhan Flash 15%')
            ->has('product.available_promos', 1));

    // Coupon-targeted product keeps Rp 200.000 price, exposes promo_badge on card and coupon info on PDP
    $this->get('/id/search?q=khimar-coupon-only')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('products.0.price', 200000)
            ->where('products.0.has_discount', false)
            ->where('products.0.promo_badge', fn (?string $badge): bool => is_string($badge) && str_contains($badge, 'KHIMAR25K')));

    $this->get('/id/products/khimar-coupon-only')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.variants.0.price', 200000)
            ->where('product.variants.0.has_discount', false)
            ->has('product.available_promos', 1)
            ->where('product.available_promos.0.code', 'KHIMAR25K'));

    // Cart & checkout show per-item discount for automatic collection promotion
    $this->post('/api/cart/items', ['variant_id' => $autoVariant->id, 'quantity' => 1])->assertRedirect();

    $this->get('/id/cart')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('cart.items.0.line_total', 500000)
            ->where('cart.items.0.item_discount', 75000)
            ->where('cart.items.0.final_line_total', 425000)
            ->where('summary.discount_total', 75000)
            ->where('summary.grand_total', 425000));

    $this->get('/id/checkout')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('cart.items.0.line_total', 500000)
            ->where('cart.items.0.item_discount', 75000)
            ->where('cart.items.0.final_line_total', 425000));
});

test('product variant sync service preserves compare_at_price for simple and matrix products', function (): void {
    $sync = app(ProductVariantSyncService::class);

    $simple = Product::query()->create([
        'slug' => 'simple-harga-coret',
        'name' => ['en' => 'Simple Strike', 'id' => 'Simple Harga Coret'],
    ]);

    $sync->syncToDatabase($simple, [
        'has_variants' => false,
        'simple_price' => 240000,
        'simple_compare_at_price' => 300000,
        'simple_stock' => 12,
        'simple_sku' => 'SMP-STRIKE',
    ]);

    expect($simple->variants()->first()?->compare_at_price)->toBe(300000);
    $hydratedSimple = $sync->hydrateFormState($simple);
    expect($hydratedSimple['simple_compare_at_price'])->toBe(300000);

    $matrixProduct = Product::query()->create([
        'slug' => 'matrix-harga-coret',
        'name' => ['en' => 'Matrix Strike', 'id' => 'Matrix Harga Coret'],
    ]);

    $options = [
        ['name' => 'Size', 'display_type' => 'pill', 'values' => ['M', 'L']],
    ];
    $rows = $sync->buildMatrixRows('matrix-harga-coret', $options, [], 350000, 10, 420000);
    expect($rows[0]['compare_at_price'])->toBe(420000);

    $sync->syncToDatabase($matrixProduct, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => $rows,
    ]);

    $hydratedMatrix = $sync->hydrateFormState($matrixProduct);
    expect($hydratedMatrix['variant_rows'][0]['compare_at_price'])->toBe(420000);
});
