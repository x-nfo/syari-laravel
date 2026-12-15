<?php

use App\Enums\OrderState;
use App\Enums\ReviewState;
use App\Enums\UserRole;
use App\Filament\Resources\Inventory\InventoryResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\ProductReviews\ProductReviewResource;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Asset;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\SiteSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

test('list products eager loads assets and variants without N+1 asset queries', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    $products = collect();

    for ($i = 1; $i <= 10; $i++) {
        $asset = Asset::factory()->create([
            'disk' => 'public',
            'source_path' => "products/sample-{$i}.jpg",
        ]);

        $product = Product::query()->create([
            'slug' => "abaya-perf-{$i}",
            'name' => ['en' => "Abaya Perf {$i}", 'id' => "Abaya Perf {$i}"],
            'image_asset_id' => $i <= 5 ? $asset->id : null,
            'featured_asset_id' => $i > 5 ? $asset->id : null,
            'is_enabled' => true,
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => "PERF-{$i}-M",
            'name' => ['en' => 'Black / M', 'id' => 'Hitam / M'],
            'price' => 250000,
            'stock_on_hand' => $i === 1 ? 0 : 12,
            'track_inventory' => true,
            'low_stock_threshold' => 5,
            'is_enabled' => true,
        ]);

        $products->push($product);
    }

    // Warm caches unrelated to the table query before measuring.
    SiteSetting::current();
    ProductReviewResource::getNavigationBadge();
    OrderResource::getNavigationBadge();
    InventoryResource::getNavigationBadge();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $component = Livewire::test(ListProducts::class)
        ->assertOk()
        ->assertCanSeeTableRecords($products);

    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    $assetQueries = $queries->filter(
        static fn (string $sql): bool => str_contains($sql, 'from "assets"') || str_contains($sql, 'from `assets`')
    );

    expect($assetQueries->count())->toBeLessThanOrEqual(2);
    $component->assertSee('12 pcs');
    $component->assertSee('Habis (0)');
});

test('admin panel favicon does not run schema introspection queries when site settings are cached', function (): void {
    SiteSetting::current();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $favicon = Filament::getPanel('admin')->getFavicon();

    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    $schemaQueries = $queries->filter(
        static fn (string $sql): bool => str_contains(strtolower($sql), 'sqlite_master')
            || str_contains(strtolower($sql), 'information_schema')
    );

    expect($favicon)->not->toBeEmpty()
        ->and($schemaQueries)->toBeEmpty();
});

test('navigation badges cache counts and invalidate on model changes', function (): void {
    Cache::flush();

    $product = Product::query()->create([
        'slug' => 'badge-cache-product',
        'name' => ['en' => 'Badge Product', 'id' => 'Produk Badge'],
    ]);

    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'BADGE-001',
        'name' => ['en' => 'M', 'id' => 'M'],
        'price' => 100000,
        'stock_on_hand' => 2,
        'track_inventory' => true,
        'low_stock_threshold' => 5,
        'is_enabled' => true,
    ]);

    $review = ProductReview::query()->create([
        'product_id' => $product->id,
        'author_name' => 'Aisyah',
        'summary' => 'Bagus',
        'body' => 'Nyaman dipakai.',
        'rating' => 5,
        'state' => ReviewState::Pending,
    ]);

    $order = Order::query()->create([
        'code' => 'ORD-BADGE-001',
        'customer_email' => 'buyer@example.com',
        'customer_name' => 'Buyer',
        'state' => OrderState::PaymentSubmitted,
        'shipping_address' => ['city' => 'Bandung'],
        'grand_total' => 100000,
    ]);

    expect(ProductReviewResource::getNavigationBadge())->toBe('1')
        ->and(OrderResource::getNavigationBadge())->toBe('1')
        ->and(InventoryResource::getNavigationBadge())->toBe('1');

    // Second read must hit cache with zero SQL queries.
    DB::flushQueryLog();
    DB::enableQueryLog();

    expect(ProductReviewResource::getNavigationBadge())->toBe('1')
        ->and(OrderResource::getNavigationBadge())->toBe('1')
        ->and(InventoryResource::getNavigationBadge())->toBe('1');

    $cachedQueries = DB::getQueryLog();
    DB::disableQueryLog();
    expect($cachedQueries)->toBeEmpty();

    // Mutating relevant fields invalidates each badge cache immediately.
    $review->update(['state' => ReviewState::Approved]);
    $order->update(['state' => OrderState::Paid]);
    $variant->update(['stock_on_hand' => 20]);

    expect(ProductReviewResource::getNavigationBadge())->toBeNull()
        ->and(OrderResource::getNavigationBadge())->toBeNull()
        ->and(InventoryResource::getNavigationBadge())->toBeNull();

    // Soft-delete / restore invalidates InventoryResource badge cache.
    $variant->update(['stock_on_hand' => 1]);
    expect(InventoryResource::getNavigationBadge())->toBe('1');

    $variant->delete();
    expect(InventoryResource::getNavigationBadge())->toBeNull();

    $variant->restore();
    expect(InventoryResource::getNavigationBadge())->toBe('1');
});
