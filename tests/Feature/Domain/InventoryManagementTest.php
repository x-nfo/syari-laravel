<?php

use App\Enums\OrderState;
use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SiteSetting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CancelOrderAction;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\InventoryService;
use App\Services\ProductVariantSyncService;
use Illuminate\Support\Facades\Mail;

test('inventory service records immutable stock movements and blocks negative stock', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    $product = Product::query()->create([
        'slug' => 'abaya-inventory-test',
        'name' => ['en' => 'Abaya Inventory', 'id' => 'Abaya Inventory'],
    ]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'INV-001',
        'name' => ['en' => 'Black / M', 'id' => 'Black / M'],
        'price' => 350000,
        'stock_on_hand' => 5,
        'track_inventory' => true,
        'low_stock_threshold' => 5,
    ]);

    $inventory = app(InventoryService::class);

    // Restock +10 -> 15
    $restock = $inventory->adjust($variant, 10, StockMovementType::Restock, 'Restock batch 2', $admin);
    expect($restock)->not->toBeNull()
        ->and($restock?->stock_before)->toBe(5)
        ->and($restock?->stock_after)->toBe(15)
        ->and($restock?->quantity_delta)->toBe(10)
        ->and($variant->refresh()->stock_on_hand)->toBe(15);

    // Opname setStock -> 12 (-3)
    $opname = $inventory->setStock($variant, 12, 'Stock opname bulanan', $admin);
    expect($opname?->quantity_delta)->toBe(-3)
        ->and($opname?->stock_after)->toBe(12)
        ->and($variant->refresh()->stock_on_hand)->toBe(12);

    // Negative stock must be rejected
    expect(fn () => $inventory->adjust($variant, -20, StockMovementType::Adjustment, 'Invalid'))
        ->toThrow(DomainException::class);

    expect($variant->refresh()->stock_on_hand)->toBe(12)
        ->and(StockMovement::query()->where('product_variant_id', $variant->id)->count())->toBe(2);
});

test('checkout, double-cancel guard, and auto-expire unpaid orders keep stock and ledger consistent', function (): void {
    Mail::fake();

    SiteSetting::current()->update(['payment_expiry_hours' => 24]);

    $product = Product::query()->create([
        'slug' => 'gamis-stock-guard',
        'name' => ['en' => 'Gamis Guard', 'id' => 'Gamis Guard'],
    ]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'GRD-001',
        'name' => ['en' => 'Mocha / L', 'id' => 'Mocha / L'],
        'price' => 400000,
        'stock_on_hand' => 10,
        'track_inventory' => true,
    ]);

    $cartService = app(CartService::class);
    $checkout = app(CheckoutService::class);
    $cancelAction = app(CancelOrderAction::class);

    // Order 1: Checkout 3 pcs -> stock 10 -> 7 + OrderPlaced movement
    $cart1 = $cartService->resolve(null, 'inv-session-1');
    $cartService->addItem($cart1, $variant, 3);
    $order1 = $checkout->placeOrder($cart1, [
        'customer_email' => 'buyer1@example.com',
        'customer_name' => 'Buyer 1',
        'shipping_address' => ['street_line1' => 'Jl. Mawar', 'city' => 'Jakarta'],
        'session_id' => 'inv-session-1',
    ]);

    expect($variant->refresh()->stock_on_hand)->toBe(7)
        ->and(StockMovement::query()->where('type', StockMovementType::OrderPlaced)->where('reference_id', $order1->id)->first()?->quantity_delta)->toBe(-3);

    // Cancel once -> stock 7 -> 10
    $cancelAction->execute($order1, reason: 'Batal', byAdmin: true);
    expect($variant->refresh()->stock_on_hand)->toBe(10);

    // Second cancel attempt MUST throw & MUST NOT double-restock
    expect(fn () => $cancelAction->execute($order1, reason: 'Duplicate cancel', byAdmin: true))
        ->toThrow(DomainException::class);
    expect($variant->refresh()->stock_on_hand)->toBe(10);

    // Order 2: Placed 30 hours ago (expired) -> auto-expire command cancels & restores stock
    $cart2 = $cartService->resolve(null, 'inv-session-2');
    $cartService->addItem($cart2, $variant, 4);
    $order2 = $checkout->placeOrder($cart2, [
        'customer_email' => 'buyer2@example.com',
        'customer_name' => 'Buyer 2',
        'shipping_address' => ['street_line1' => 'Jl. Melati', 'city' => 'Bandung'],
        'session_id' => 'inv-session-2',
    ]);
    $order2->update([
        'placed_at' => now()->subHours(30),
        'payment_expires_at' => now()->subHours(6),
    ]);

    expect($variant->refresh()->stock_on_hand)->toBe(6);

    // Dry-run does not modify anything
    $this->artisan('karima:expire-unpaid-orders --dry-run')->assertSuccessful();
    expect($order2->refresh()->state)->toBe(OrderState::AwaitingPayment)
        ->and($variant->refresh()->stock_on_hand)->toBe(6);

    // Real run expires order2, restores 4 pcs -> 10, logs OrderExpired movement
    $this->artisan('karima:expire-unpaid-orders')->assertSuccessful();
    expect($order2->refresh()->state)->toBe(OrderState::Cancelled)
        ->and($variant->refresh()->stock_on_hand)->toBe(10)
        ->and(StockMovement::query()->where('type', StockMovementType::OrderExpired)->where('reference_id', $order2->id)->first()?->quantity_delta)->toBe(4);
});

test('product variant sync prevents stale stock overwrite and supports untracked pre-order variants', function (): void {
    $product = Product::query()->create([
        'slug' => 'khimar-stale-guard',
        'name' => ['en' => 'Khimar Guard', 'id' => 'Khimar Guard'],
    ]);

    $sync = app(ProductVariantSyncService::class);
    $sync->syncToDatabase($product, [
        'has_variants' => false,
        'simple_price' => 180000,
        'simple_stock' => 10,
        'simple_sku' => 'KHM-STALE',
        'simple_track_inventory' => true,
        'simple_low_stock_threshold' => 3,
    ]);

    $variant = $product->variants()->firstOrFail();
    expect($variant->stock_on_hand)->toBe(10)
        ->and($variant->low_stock_threshold)->toBe(3);

    // Admin opens Edit form (hydrated simple_stock=10, simple_original_stock=10)
    $hydrated = $sync->hydrateFormState($product);

    // Meanwhile a customer buys 2 pcs -> DB stock drops to 8
    app(InventoryService::class)->adjust($variant, -2, StockMovementType::OrderPlaced, 'Concurrent checkout');
    expect($variant->refresh()->stock_on_hand)->toBe(8);

    // Admin saves product without changing simple_stock (still 10 === simple_original_stock 10)
    // DB stock MUST remain 8 (no stale overwrite!)
    $sync->syncToDatabase($product, [
        ...$hydrated,
        'simple_price' => 195000,
    ]);
    expect($variant->refresh()->stock_on_hand)->toBe(8)
        ->and($variant->price)->toBe(195000);

    // Admin explicitly changes stock to 25 -> DB updates to 25 & records movement (+17)
    $sync->syncToDatabase($product, [
        ...$hydrated,
        'simple_stock' => 25,
    ]);
    expect($variant->refresh()->stock_on_hand)->toBe(25)
        ->and(StockMovement::query()->where('product_variant_id', $variant->id)->latest('id')->first()?->quantity_delta)->toBe(17);

    // Pre-Order / Untracked inventory allows checkout even at 0 stock
    $sync->syncToDatabase($product, [
        ...$hydrated,
        'simple_stock' => 0,
        'simple_original_stock' => 25,
        'simple_track_inventory' => false,
    ]);
    expect($variant->refresh()->track_inventory)->toBeFalse()
        ->and($variant->hasStockFor(5))->toBeTrue();
});

test('filament inventory and stock movement admin pages render cleanly', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    $this->get('/admin/inventory')->assertOk()->assertSee('Manajemen Stok');
    $this->get('/admin/stock-movements')->assertOk()->assertSee('Kartu Stok');
    $this->get('/admin/products')->assertOk();
});
