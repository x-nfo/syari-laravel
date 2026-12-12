<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function makeTestVariant(int $stock = 5, bool $trackInventory = true): ProductVariant
{
    $product = Product::query()->create([
        'slug' => 'gamis-test-'.uniqid(),
        'name' => ['id' => 'Gamis Test', 'en' => 'Test Gamis'],
        'weight' => 300,
        'is_enabled' => true,
    ]);

    return ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'SKU-'.uniqid(),
        'name' => ['id' => 'Standar', 'en' => 'Standard'],
        'price' => 250000,
        'stock_on_hand' => $stock,
        'track_inventory' => $trackInventory,
        'is_enabled' => true,
    ]);
}

test('cart add and update validate stock and max item quantity limit', function (): void {
    $variant = makeTestVariant(stock: 5, trackInventory: true);

    // Adding within stock succeeds
    $this->post('/api/cart/items', [
        'variant_id' => $variant->id,
        'quantity' => 3,
    ])->assertRedirect();

    $item = CartItem::query()->where('product_variant_id', $variant->id)->firstOrFail();
    expect($item->quantity)->toBe(3);

    // Adding more than remaining stock fails with domain error
    $this->post('/api/cart/items', [
        'variant_id' => $variant->id,
        'quantity' => 3,
    ])->assertRedirect()->assertSessionHas('error');

    expect($item->fresh()->quantity)->toBe(3);

    // Updating quantity within stock succeeds
    $this->patch("/api/cart/items/{$item->id}", [
        'quantity' => 5,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($item->fresh()->quantity)->toBe(5);

    // Updating quantity above stock fails with session error and preserves previous quantity
    $this->patch("/api/cart/items/{$item->id}", [
        'quantity' => 6,
    ])->assertRedirect()->assertSessionHas('error');

    expect($item->fresh()->quantity)->toBe(5);

    // Updating quantity above CartService::MAX_ITEM_QUANTITY fails validation
    $this->patchJson("/api/cart/items/{$item->id}", [
        'quantity' => CartService::MAX_ITEM_QUANTITY + 1,
    ])->assertUnprocessable()->assertJsonValidationErrors('quantity');

    // Updating quantity to 0 removes the item
    $this->patch("/api/cart/items/{$item->id}", [
        'quantity' => 0,
    ])->assertRedirect();

    expect(CartItem::query()->find($item->id))->toBeNull();
});

test('cart page and cart drawer clamp max_quantity to min(99, stock_on_hand)', function (): void {
    $cappedVariant = makeTestVariant(stock: 150, trackInventory: true);
    $limitedVariant = makeTestVariant(stock: 4, trackInventory: true);
    $untrackedVariant = makeTestVariant(stock: 0, trackInventory: false);

    $this->post('/api/cart/items', ['variant_id' => $cappedVariant->id, 'quantity' => 2])->assertRedirect();
    $this->post('/api/cart/items', ['variant_id' => $limitedVariant->id, 'quantity' => 1])->assertRedirect();
    $this->post('/api/cart/items', ['variant_id' => $untrackedVariant->id, 'quantity' => 1])->assertRedirect();

    $this->get('/id/cart')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('storefront/cart')
            ->has('cart.items', 3)
            ->where('cart.items.0.max_quantity', CartService::MAX_ITEM_QUANTITY)
            ->where('cart.items.1.max_quantity', 4)
            ->where('cart.items.2.max_quantity', CartService::MAX_ITEM_QUANTITY)
            ->where('cartDrawer.items.0.max_quantity', CartService::MAX_ITEM_QUANTITY)
            ->where('cartDrawer.items.1.max_quantity', 4)
            ->where('cartDrawer.items.2.max_quantity', CartService::MAX_ITEM_QUANTITY)
        );
});

test('cart service rejects combined quantity exceeding MAX_ITEM_QUANTITY', function (): void {
    $variant = makeTestVariant(stock: 200, trackInventory: true);
    $cart = Cart::query()->create(['session_id' => 'test-session-cap']);
    $service = app(CartService::class);

    $service->addItem($cart, $variant, 80);

    expect(fn () => $service->addItem($cart, $variant, 20))
        ->toThrow(DomainException::class);

    expect(fn () => $service->updateItemQuantity($cart, $cart->items()->firstOrFail()->id, 100))
        ->toThrow(DomainException::class);
});
