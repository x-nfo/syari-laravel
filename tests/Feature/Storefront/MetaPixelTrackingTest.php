<?php

use App\Enums\OrderState;
use App\Enums\PromotionType;
use App\Events\OrderPaid;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\SiteSetting;
use App\Support\MetaAttribution;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

function metaOrder(array $overrides = []): Order
{
    $order = Order::query()->create(array_merge([
        'code' => 'KRM-SECRET-'.strtoupper(bin2hex(random_bytes(4))),
        'session_id' => 'sess-'.bin2hex(random_bytes(4)),
        'customer_email' => 'Buyer@Example.com',
        'customer_name' => 'Siti Aisyah Rahma',
        'customer_phone' => '0812-3456-7890',
        'state' => OrderState::Paid,
        'shipping_address' => [
            'city' => 'Kota Bandung',
            'province' => 'Jawa Barat',
            'postal_code' => '40111',
            'street_line1' => 'Jl. Rahasia No. 9',
        ],
        'subtotal' => 450000,
        'shipping_total' => 15000,
        'grand_total' => 465000,
        'placed_at' => now()->subHour(),
        'paid_at' => now(),
        'locale' => 'id',
        'fb_fbp' => 'fb.1.1700000000000.1234567890',
        'fb_fbc' => 'fb.1.1700000000000.AbCdEf_12',
        'fb_client_ip' => '203.0.113.7',
        'fb_user_agent' => 'Mozilla/5.0 TestAgent',
    ], $overrides));

    $product = Product::query()->create([
        'slug' => 'abaya-'.bin2hex(random_bytes(3)),
        'name' => ['id' => 'Abaya Zahra', 'en' => 'Zahra Abaya'],
    ]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'ZHR-'.bin2hex(random_bytes(3)),
        'name' => ['id' => 'Ukuran M', 'en' => 'Size M'],
        'price' => 450000,
        'stock_on_hand' => 10,
    ]);

    OrderItem::query()->create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_variant_id' => $variant->id,
        'product_name' => 'Abaya Zahra',
        'variant_name' => 'M',
        'sku' => 'ZHR-M',
        'unit_price' => 450000,
        'quantity' => 1,
        'line_total' => 450000,
    ]);

    return $order;
}

function configureMeta(array $overrides = []): void
{
    SiteSetting::current()->update(array_merge([
        'meta_pixel_id' => '123456789012345',
        'meta_capi_token' => 'EAAB-secret-token',
    ], $overrides));
}

test('paid order sends one Purchase to Conversions API without leaking the order code or plain PII', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
    configureMeta();
    $order = metaOrder();

    OrderPaid::dispatch($order);

    Http::assertSentCount(1);
    $variantId = (string) $order->items()->value('product_variant_id');

    Http::assertSent(function ($request) use ($order, $variantId): bool {
        $body = $request->body();
        $event = $request->data()['data'][0];

        return str_contains($request->url(), '/123456789012345/events')
            && $request->hasHeader('Authorization', 'Bearer EAAB-secret-token')
            && ! str_contains($request->url(), 'EAAB-secret-token')
            // Order code must never reach Meta, in any field or encoding of it.
            && ! str_contains($body, $order->code)
            && ! str_contains($body, urlencode($order->code))
            // Plain-text PII must never be sent.
            && ! str_contains(strtolower($body), 'buyer@example.com')
            && ! str_contains($body, '08123456789')
            && $event['event_name'] === 'Purchase'
            && $event['action_source'] === 'website'
            && $event['event_time'] === $order->paid_at->timestamp
            && str_starts_with($event['event_id'], 'purchase_')
            && $event['event_source_url'] === route('storefront.checkout', ['lang' => 'id'])
            && $event['user_data']['em'] === [hash('sha256', 'buyer@example.com')]
            && $event['user_data']['ph'] === [hash('sha256', '6281234567890')]
            && $event['user_data']['fn'] === [hash('sha256', 'siti')]
            && $event['user_data']['ln'] === [hash('sha256', 'aisyah rahma')]
            && $event['user_data']['ct'] === [hash('sha256', 'kotabandung')]
            && $event['user_data']['fbp'] === 'fb.1.1700000000000.1234567890'
            && $event['user_data']['fbc'] === 'fb.1.1700000000000.AbCdEf_12'
            && $event['user_data']['client_ip_address'] === '203.0.113.7'
            && $event['custom_data']['currency'] === 'IDR'
            && $event['custom_data']['value'] === 465000
            && $event['custom_data']['content_ids'] === [$variantId]
            && $event['custom_data']['contents'] === [['id' => $variantId, 'quantity' => 1, 'item_price' => 450000]];
    });

    expect($order->refresh()->meta_purchase_sent_at)->not->toBeNull();

    // Replayed event (retry, duplicate dispatch) must not double count revenue.
    OrderPaid::dispatch($order->refresh());
    Http::assertSentCount(1);
});

test('purchase event is skipped when Conversions API is not configured', function (): void {
    Http::fake();
    SiteSetting::current()->update(['meta_pixel_id' => '123456789012345', 'meta_capi_token' => null]);
    $order = metaOrder();

    OrderPaid::dispatch($order);

    Http::assertNothingSent();
    expect($order->refresh()->meta_purchase_sent_at)->toBeNull();
});

test('test event code is forwarded only when set', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
    configureMeta(['meta_test_event_code' => 'TEST123']);

    OrderPaid::dispatch(metaOrder());

    Http::assertSent(fn ($request): bool => ($request->data()['test_event_code'] ?? null) === 'TEST123');
});

test('failed delivery releases the claim so the retry can send again', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::sequence()
        ->push(['error' => 'bad'], 500)
        ->push(['events_received' => 1], 200)]);
    configureMeta();
    $order = metaOrder();

    expect(fn () => OrderPaid::dispatch($order))->toThrow(Exception::class);
    expect($order->refresh()->meta_purchase_sent_at)->toBeNull();

    OrderPaid::dispatch($order);

    expect($order->refresh()->meta_purchase_sent_at)->not->toBeNull();
});

test('payments older than the Meta window are not sent', function (): void {
    Http::fake();
    configureMeta();
    $order = metaOrder(['paid_at' => now()->subDays(8)]);

    OrderPaid::dispatch($order);

    Http::assertNothingSent();
    expect($order->refresh()->meta_purchase_sent_at)->toBeNull();
});

test('capi token is encrypted at rest', function (): void {
    configureMeta();

    $raw = DB::table('site_settings')->value('meta_capi_token');

    expect($raw)->not->toBe('EAAB-secret-token')
        ->and(SiteSetting::current()->meta_capi_token)->toBe('EAAB-secret-token');
});

test('attribution only keeps well-formed Meta cookies', function (): void {
    $good = Request::create('/', 'POST', cookies: [
        '_fbp' => 'fb.1.1700000000000.1234567890',
        '_fbc' => 'fb.1.1700000000000.AbCdEf_12',
    ], server: ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'UA/1']);

    expect(MetaAttribution::fromRequest($good))->toBe([
        'fb_fbp' => 'fb.1.1700000000000.1234567890',
        'fb_fbc' => 'fb.1.1700000000000.AbCdEf_12',
        'fb_client_ip' => '203.0.113.7',
        'fb_user_agent' => 'UA/1',
    ]);

    $bad = Request::create('/', 'POST', cookies: [
        '_fbp' => '<script>alert(1)</script>',
        '_fbc' => str_repeat('x', 400),
    ]);

    expect(MetaAttribution::fromRequest($bad))
        ->fb_fbp->toBeNull()
        ->fb_fbc->toBeNull();
});

test('Meta browser cookies are readable server-side (not encrypted by Laravel)', function (): void {
    $encrypter = app(EncryptCookies::class);

    expect($encrypter->isDisabled('_fbp'))->toBeTrue()
        ->and($encrypter->isDisabled('_fbc'))->toBeTrue()
        ->and($encrypter->isDisabled('laravel_session'))->toBeFalse();
});

test('order-code pages force a full document load for Inertia visits', function (): void {
    configureMeta();
    $order = metaOrder(['state' => OrderState::AwaitingPayment, 'paid_at' => null]);
    $inertia = [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/')),
    ];

    // Arriving from another page: hard load, so pixel/gtag are not in memory.
    foreach ([
        "/id/checkout/confirmation/{$order->code}",
        "/id/checkout/success/{$order->code}",
        '/id/track-order',
    ] as $path) {
        $this->get($path, $inertia + ['Referer' => url('/id/products/abaya')])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url($path));
    }

    // Missing Referer: unknown origin, take the safe path.
    $this->get("/id/checkout/confirmation/{$order->code}", $inertia)->assertStatus(409);

    // Same-page follow-ups (back() after an action) stay SPA.
    $this->get("/id/checkout/confirmation/{$order->code}", $inertia + ['Referer' => url("/id/checkout/confirmation/{$order->code}")])
        ->assertStatus(302);

    // Polling uses partial reloads of the current page.
    $this->get("/id/checkout/confirmation/{$order->code}", $inertia + [
        'X-Inertia-Partial-Component' => 'storefront/checkout-confirmation',
        'X-Inertia-Partial-Data' => 'order',
    ])->assertStatus(302);

    // Non-order pages and plain document loads are untouched.
    $this->get('/id', $inertia + ['Referer' => url('/id/products/abaya')])->assertOk();
    $this->get('/id/track-order')->assertOk();
});

test('adding to cart flashes a pixel AddToCart payload with server-side id and value', function (): void {
    $product = Product::query()->create([
        'slug' => 'abaya-zahra',
        'name' => ['id' => 'Abaya Zahra', 'en' => 'Zahra Abaya'],
    ]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'ZHR-M',
        'name' => ['id' => 'Ukuran M', 'en' => 'Size M'],
        'price' => 450000,
        'stock_on_hand' => 10,
    ]);

    $this->post('/api/cart/items', ['variant_id' => $variant->id, 'quantity' => 2])
        ->assertRedirect()
        ->assertSessionHas('meta_pixel', fn (array $pixel): bool => $pixel['event'] === 'AddToCart'
            && $pixel['params']['content_ids'] === [(string) $variant->id]
            && $pixel['params']['value'] === 900000
            && $pixel['params']['currency'] === 'IDR');
});

test('adding to cart flashes AddToCart value using effective automatic promotion price', function (): void {
    $product = Product::query()->create([
        'slug' => 'abaya-pixel-promo',
        'name' => ['id' => 'Abaya Pixel Promo', 'en' => 'Pixel Promo Abaya'],
    ]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'PXL-PROMO-M',
        'name' => ['id' => 'Ukuran M', 'en' => 'Size M'],
        'price' => 500000,
        'stock_on_hand' => 10,
    ]);

    Promotion::query()->create([
        'code' => null,
        'name' => 'Auto Promo 20%',
        'type' => PromotionType::SpecificProductsPercentage,
        'discount_value' => 20,
        'target_product_ids' => [$product->id],
        'is_active' => true,
    ]);

    // 500,000 - 20% = 400,000 per unit * 2 = 800,000 (not 1,000,000)
    $this->post('/api/cart/items', ['variant_id' => $variant->id, 'quantity' => 2])
        ->assertRedirect()
        ->assertSessionHas('meta_pixel', fn (array $pixel): bool => $pixel['event'] === 'AddToCart'
            && $pixel['params']['content_ids'] === [(string) $variant->id]
            && $pixel['params']['value'] === 800000
            && $pixel['params']['currency'] === 'IDR');
});
