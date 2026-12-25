<?php

use App\Enums\PromotionType;
use App\Enums\UserRole;
use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\User;

test('active and upcoming flash sales render on homepage, dedicated flash-sale page, product detail page, and filament admin', function (): void {
    $collection = Collection::query()->create([
        'slug' => 'flash-edisi',
        'name' => ['id' => 'Edisi Flash', 'en' => 'Flash Edition'],
        'is_active' => true,
    ]);

    $product = Product::query()->create([
        'slug' => 'abaya-flash-sale',
        'name' => ['id' => 'Abaya Flash Sale', 'en' => 'Flash Sale Abaya'],
        'is_enabled' => true,
        'is_featured' => true,
    ]);
    $product->collections()->attach($collection->id);

    ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'FLS-001',
        'name' => ['id' => 'Hitam / M', 'en' => 'Black / M'],
        'price' => 400000,
        'stock_on_hand' => 15,
    ]);

    // Active flash sale (25% off, 3/20 quota used, ends in 4 hours)
    $activeFlash = Promotion::query()->create([
        'code' => null,
        'name' => 'Payday Midnight Flash 25%',
        'description' => 'Potongan kilat khusus koleksi pilihan.',
        'type' => PromotionType::SpecificProductsPercentage,
        'discount_value' => 25,
        'target_collection_ids' => [$collection->id],
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addHours(4),
        'usage_limit' => 20,
        'is_active' => true,
        'is_flash_sale' => true,
        'flash_sale_badge' => 'Payday Flash',
    ]);
    $activeFlash->forceFill(['usage_count' => 3])->save();

    // Upcoming flash sale (starts tomorrow)
    Promotion::query()->create([
        'code' => null,
        'name' => 'Weekend Flash 30%',
        'type' => PromotionType::PercentageOrder,
        'discount_value' => 30,
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDays(2),
        'is_active' => true,
        'is_flash_sale' => true,
        'flash_sale_badge' => 'Weekend Flash',
    ]);

    // Legacy 301 redirect
    $this->get('/flash-sale')->assertRedirect('/id/flash-sale')->assertStatus(301);

    // Homepage surfaces active flash sale + shared hasActiveFlashSale flag
    $this->get('/id')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('hasActiveFlashSale', true)
            ->where('flashSale.name', 'Payday Midnight Flash 25%')
            ->where('flashSale.badge', 'Payday Flash')
            ->where('flashSale.usage_count', 3)
            ->where('flashSale.usage_limit', 20)
            ->where('flashSale.remaining_quota', 17)
            ->where('flashSale.products.0.price', 300000)
            ->where('flashSale.products.0.original_price', 400000)
            ->where('flashSale.products.0.is_flash_sale', true)
            ->where('flashSale.products.0.flash_sale_badge', 'Payday Flash'));

    // Dedicated Flash Sale page exposes both active and upcoming sessions
    $this->get('/id/flash-sale')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('storefront/flash-sale')
            ->has('activeSessions', 1)
            ->where('activeSessions.0.products.0.slug', 'abaya-flash-sale')
            ->has('upcomingSessions', 1)
            ->where('upcomingSessions.0.name', 'Weekend Flash 30%'));

    // Product detail page exposes live flash sale metadata on variant
    $this->get('/id/products/abaya-flash-sale')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.variants.0.price', 300000)
            ->where('product.variants.0.original_price', 400000)
            ->where('product.variants.0.is_flash_sale', true)
            ->where('product.variants.0.applied_auto_promo.is_flash_sale', true)
            ->where('product.variants.0.applied_auto_promo.usage_limit', 20));

    // When active flash sale ends, homepage falls back to upcomingFlashSale teaser
    $activeFlash->update(['ends_at' => now()->subMinute()]);

    $this->get('/id')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('hasActiveFlashSale', false)
            ->where('flashSale', null)
            ->where('upcomingFlashSale.name', 'Weekend Flash 30%'));

    // Filament admin renders flash sale badge cleanly
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin)
        ->get('/admin/promotions')
        ->assertOk()
        ->assertSee('PAYDAY FLASH');
});

test('flash sale targeting only target_variant_ids surfaces product on flash sale page', function (): void {
    $product = Product::query()->create([
        'slug' => 'khimar-flash-variant-only',
        'name' => ['id' => 'Khimar Flash Varian', 'en' => 'Variant Flash Khimar'],
        'is_enabled' => true,
    ]);
    $targetVariant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'FLV-001',
        'name' => ['id' => 'Sage / M', 'en' => 'Sage / M'],
        'price' => 200000,
        'stock_on_hand' => 10,
    ]);
    ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'FLV-002',
        'name' => ['id' => 'Black / L', 'en' => 'Black / L'],
        'price' => 200000,
        'stock_on_hand' => 10,
    ]);

    Promotion::query()->create([
        'code' => null,
        'name' => 'Flash Varian Sage 20%',
        'type' => PromotionType::SpecificProductsPercentage,
        'discount_value' => 20,
        'target_variant_ids' => [$targetVariant->id],
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addHours(2),
        'is_active' => true,
        'is_flash_sale' => true,
        'flash_sale_badge' => 'Flash Sage',
    ]);

    $this->get('/id/flash-sale')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('activeSessions', 1)
            ->where('activeSessions.0.products.0.slug', 'khimar-flash-variant-only'));
});
