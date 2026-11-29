<?php

use App\Enums\PromotionType;
use App\Enums\UserRole;
use App\Events\OrderPlaced;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\User;
use App\Services\BankTransferService;
use App\Services\CancelOrderAction;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

function checkoutSecurityVariant(string $sku, int $stock = 5, int $price = 100000): ProductVariant
{
    $product = Product::query()->create([
        'slug' => 'security-'.strtolower($sku),
        'name' => ['id' => 'Produk '.$sku, 'en' => 'Product '.$sku],
        'weight' => 400,
    ]);

    return ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => $sku,
        'name' => ['id' => 'Varian '.$sku, 'en' => 'Variant '.$sku],
        'price' => $price,
        'stock_on_hand' => $stock,
        'track_inventory' => true,
    ]);
}

test('checkout is idempotent and cannot create duplicate orders or double-decrement stock', function (): void {
    Event::fake([OrderPlaced::class]);

    $variant = checkoutSecurityVariant('IDEM-1', stock: 5);
    $cartService = app(CartService::class);
    $cart = $cartService->resolve(null, 'security-idem-session');
    $cartService->addItem($cart, $variant, 2);

    $input = [
        'customer_email' => 'idem@example.com',
        'customer_name' => 'Idem Customer',
        'shipping_address' => ['street_line1' => 'Jl. Idem', 'city' => 'Jakarta'],
        'session_id' => 'security-idem-session',
        'idempotency_key' => 'idem-key-0001',
    ];

    $checkout = app(CheckoutService::class);
    $first = $checkout->placeOrder($cart, $input);
    $second = $checkout->placeOrder($cart->refresh(), $input);

    expect($second->id)->toBe($first->id)
        ->and(Order::query()->count())->toBe(1)
        ->and($variant->refresh()->stock_on_hand)->toBe(3);

    Event::assertDispatchedTimes(OrderPlaced::class, 1);

    expect(fn () => $checkout->placeOrder($cart->refresh(), [...$input, 'idempotency_key' => null]))
        ->toThrow(DomainException::class);
});

test('client shipping cost payload is ignored and server tariff is authoritative', function (): void {
    config()->set('services.rajaongkir.api_key', 'test-rajaongkir-key');
    config()->set('services.rajaongkir.origin_id', 6186);

    Http::fake([
        'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => Http::response([
            'meta' => ['code' => 200, 'status' => 'success', 'message' => 'ok'],
            'data' => [
                ['name' => 'JNE', 'service' => 'REG', 'description' => 'Reguler', 'cost' => 25000, 'etd' => '2-3 days'],
            ],
        ]),
    ]);

    $variant = checkoutSecurityVariant('SHIP-1', stock: 5, price: 100000);

    $this->post('/api/cart/items', ['variant_id' => $variant->id, 'quantity' => 1])->assertRedirect();
    $this->post('/api/cart/shipping', [
        'destination_id' => '12345',
        'courier' => 'jne',
        'service' => 'REG',
        'cost' => 0,
        'etd' => '1 hari',
    ])->assertRedirect();

    $this->post('/id/checkout', [
        'customer_name' => 'Shipping Tamper',
        'customer_email' => 'shipping@example.com',
        'customer_phone' => '08123456789',
        'street_line1' => 'Jl. Ongkir',
        'city' => 'Jakarta',
        'postal_code' => '12730',
        'rajaongkir_destination_id' => '12345',
        'shipping_courier' => 'jne',
        'shipping_service' => 'REG',
        'shipping_cost' => 0,
        'shipping_etd' => 'gratis',
    ])->assertRedirect();

    $order = Order::query()->where('customer_email', 'shipping@example.com')->firstOrFail();

    expect($order->shipping_total)->toBe(25000)
        ->and($order->shipping_etd)->toBe('2-3 days')
        ->and($order->grand_total)->toBe(125000);
});

test('order confirmation and receipt upload reject non-owners without leaking PII', function (): void {
    Storage::fake('local');

    $owner = User::factory()->create(['role' => UserRole::Customer]);
    $stranger = User::factory()->create(['role' => UserRole::Customer]);

    $variant = checkoutSecurityVariant('IDOR-1');
    $cart = app(CartService::class)->resolve($owner, null);
    app(CartService::class)->addItem($cart, $variant, 1);

    $order = app(CheckoutService::class)->placeOrder($cart, [
        'customer_email' => $owner->email,
        'customer_name' => $owner->name,
        'shipping_address' => ['street_line1' => 'Jl. Rahasia', 'city' => 'Jakarta'],
        'session_id' => 'idor-owner-session',
    ], $owner);

    $this->actingAs($stranger)
        ->get("/id/checkout/confirmation/{$order->code}")
        ->assertForbidden();

    $this->actingAs($stranger)
        ->post("/id/checkout/confirmation/{$order->code}/receipt", [
            'receipt' => UploadedFile::fake()->image('fake.jpg'),
        ])
        ->assertForbidden();

    $this->actingAs($stranger)
        ->get("/id/checkout/success/{$order->code}")
        ->assertForbidden();

    $this->actingAs($owner)
        ->get("/id/checkout/confirmation/{$order->code}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('order.customer_email', $owner->email));

    $signedUrl = URL::signedRoute('storefront.checkout.confirmation', [
        'lang' => 'id',
        'orderCode' => $order->code,
    ]);

    $this->actingAs($stranger);
    $this->get($signedUrl)->assertOk();
    $this->get($signedUrl.'&tampered=1')->assertForbidden();
});

test('per-customer coupon limit is enforced by an atomic usage ledger and released on cancel', function (): void {
    $variant = checkoutSecurityVariant('LIMIT-1', stock: 10);

    $promo = Promotion::query()->create([
        'code' => 'LIMIT1',
        'name' => 'Sekali Pakai',
        'type' => PromotionType::FixedOrder,
        'discount_value' => 10000,
        'usage_limit' => 10,
        'per_customer_limit' => 1,
        'is_active' => true,
    ]);

    $cartService = app(CartService::class);
    $checkout = app(CheckoutService::class);

    $cart1 = $cartService->resolve(null, 'limit-session-1');
    $cartService->addItem($cart1, $variant, 1);
    $cartService->applyCoupon($cart1, 'LIMIT1');

    $order1 = $checkout->placeOrder($cart1, [
        'customer_email' => 'limit@example.com',
        'customer_name' => 'Limit Customer',
        'shipping_address' => ['street_line1' => 'Jl. Limit', 'city' => 'Jakarta'],
        'session_id' => 'limit-session-1',
    ]);

    expect(DB::table('promotion_usages')->where('promotion_id', $promo->id)->count())->toBe(1);

    $cart2 = $cartService->resolve(null, 'limit-session-2');
    $cartService->addItem($cart2, $variant, 1);
    $cartService->applyCoupon($cart2, 'LIMIT1');

    expect(fn () => $checkout->placeOrder($cart2, [
        'customer_email' => 'limit@example.com',
        'customer_name' => 'Limit Customer',
        'shipping_address' => ['street_line1' => 'Jl. Limit', 'city' => 'Jakarta'],
        'session_id' => 'limit-session-2',
    ]))->toThrow(DomainException::class);

    app(CancelOrderAction::class)->execute($order1, reason: 'Test release', byAdmin: true);

    expect(DB::table('promotion_usages')->where('order_id', $order1->id)->count())->toBe(0);

    $cart3 = $cartService->resolve(null, 'limit-session-3');
    $cartService->addItem($cart3, $variant, 1);
    $cartService->applyCoupon($cart3, 'LIMIT1');

    $order3 = $checkout->placeOrder($cart3, [
        'customer_email' => 'limit@example.com',
        'customer_name' => 'Limit Customer',
        'shipping_address' => ['street_line1' => 'Jl. Limit', 'city' => 'Jakarta'],
        'session_id' => 'limit-session-3',
    ]);

    expect($order3->discount_total)->toBe(10000);
});

test('checkout rejects the second order when stock is exhausted and never goes negative', function (): void {
    $variant = checkoutSecurityVariant('OVER-1', stock: 1);
    $cartService = app(CartService::class);

    $cart1 = $cartService->resolve(null, 'over-session-1');
    $cartService->addItem($cart1, $variant, 1);

    $cart2 = $cartService->resolve(null, 'over-session-2');
    $cartService->addItem($cart2, $variant, 1);

    $checkout = app(CheckoutService::class);

    $order1 = $checkout->placeOrder($cart1, [
        'customer_email' => 'over1@example.com',
        'customer_name' => 'Over One',
        'shipping_address' => ['street_line1' => 'Jl. Over', 'city' => 'Jakarta'],
        'session_id' => 'over-session-1',
    ]);

    expect($order1)->not->toBeNull()
        ->and($variant->refresh()->stock_on_hand)->toBe(0);

    expect(fn () => $checkout->placeOrder($cart2, [
        'customer_email' => 'over2@example.com',
        'customer_name' => 'Over Two',
        'shipping_address' => ['street_line1' => 'Jl. Over', 'city' => 'Jakarta'],
        'session_id' => 'over-session-2',
    ]))->toThrow(DomainException::class);

    expect($variant->refresh()->stock_on_hand)->toBe(0)
        ->and(Order::query()->count())->toBe(1);
});

test('guest checkout does not attach an order to an existing password-protected account', function (): void {
    $existing = User::factory()->create([
        'role' => UserRole::Customer,
        'email' => 'existing@example.com',
    ]);

    $variant = checkoutSecurityVariant('GUEST-1');
    $cart = app(CartService::class)->resolve(null, 'guest-existing-session');
    app(CartService::class)->addItem($cart, $variant, 1);

    $order = app(CheckoutService::class)->placeOrder($cart, [
        'customer_email' => $existing->email,
        'customer_name' => 'Guest Impostor',
        'shipping_address' => ['street_line1' => 'Jl. Guest', 'city' => 'Jakarta'],
        'session_id' => 'guest-existing-session',
    ]);

    expect($order->user_id)->toBeNull();
});

test('payment receipts are served only through expiring signed links', function (): void {
    Storage::fake('local');

    $variant = checkoutSecurityVariant('RECEIPT-1');
    $cart = app(CartService::class)->resolve(null, 'receipt-session');
    app(CartService::class)->addItem($cart, $variant, 1);

    $order = app(CheckoutService::class)->placeOrder($cart, [
        'customer_email' => 'receipt@example.com',
        'customer_name' => 'Receipt Customer',
        'shipping_address' => ['street_line1' => 'Jl. Bukti', 'city' => 'Jakarta'],
        'session_id' => 'receipt-session',
    ]);

    app(BankTransferService::class)->uploadReceipt(
        $order,
        UploadedFile::fake()->image('proof.jpg'),
        'local',
    );

    $signedUrl = $order->refresh()->paymentReceiptUrl();
    expect($signedUrl)->not->toBeNull();

    $this->get($signedUrl)->assertOk();
    $this->get('/payment-receipts/'.$order->id)->assertForbidden();
});
