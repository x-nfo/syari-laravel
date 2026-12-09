<?php

declare(strict_types=1);

use App\Data\ShippingQuoteResult;
use App\Enums\OrderState;
use App\Enums\PermissionName;
use App\Enums\UserRole;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\ShippingRateCache;
use App\Models\User;
use App\Services\ShippingRateService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('services.rajaongkir.key', 'test-api-key');
    config()->set('services.rajaongkir.origin_id', 6186);
    config()->set('services.rajaongkir.base_url', 'https://rajaongkir.komerce.id/api/v1');
    config()->set('services.rajaongkir.couriers', ['jne']);
    Cache::flush();
});

test('cost endpoint validates missing destination and invalid weight with friendly messages', function (): void {
    $this->postJson('/api/rajaongkir/cost', [
        'destination' => 0,
        'weight' => 0,
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['destination', 'weight']);
});

test('cost endpoint sanitizes vendor name and raw upstream errors on 429 and connection exceptions', function (): void {
    Http::fake([
        'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => Http::response([
            'meta' => ['code' => 429, 'status' => 'error', 'message' => 'RajaOngkir secret quota exhausted'],
            'data' => null,
        ], 429),
    ]);

    $rateLimitResponse = $this->postJson('/api/rajaongkir/cost', [
        'destination' => 17593,
        'weight' => 1000,
    ])->assertStatus(429);

    expect($rateLimitResponse->json('status'))->toBe(ShippingQuoteResult::STATUS_ERROR)
        ->and($rateLimitResponse->json('message'))->not->toContain('RajaOngkir')
        ->and($rateLimitResponse->json('message'))->not->toContain('secret quota');

    Cache::flush();

    Http::fake([
        'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => function (): never {
            throw new ConnectionException('cURL error 28: Operation timed out after 5000 milliseconds');
        },
    ]);

    $timeoutResponse = $this->postJson('/api/rajaongkir/cost', [
        'destination' => 17593,
        'weight' => 1000,
    ])->assertStatus(503);

    expect($timeoutResponse->json('status'))->toBe(ShippingQuoteResult::STATUS_ERROR)
        ->and($timeoutResponse->json('message'))->not->toContain('cURL')
        ->and($timeoutResponse->json('message'))->not->toContain('RajaOngkir');
});

test('cost endpoint returns empty status when api succeeds with no courier services', function (): void {
    Http::fake([
        'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => Http::response([
            'meta' => ['code' => 200, 'status' => 'success', 'message' => 'ok'],
            'data' => [],
        ], 200),
    ]);

    $response = $this->postJson('/api/rajaongkir/cost', [
        'destination' => 17593,
        'weight' => 1000,
    ])->assertOk();

    expect($response->json('status'))->toBe(ShippingQuoteResult::STATUS_EMPTY)
        ->and($response->json('options'))->toBe([])
        ->and($response->json('message'))->toContain('Tidak ada layanan kurir');
});

test('repeated shipping failures and stale fallback send database notifications to authorized admins', function (): void {
    $role = Role::query()->where('name', UserRole::Admin->value)->first();
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    if ($role !== null) {
        $admin->roles()->syncWithoutDetaching([$role->id]);
    }

    // Seed stale cache for destination 200
    ShippingRateCache::query()->create([
        'cache_key' => ShippingRateService::cacheKey('6186', '200', 1000, 'jne'),
        'origin_id' => '6186',
        'destination_id' => '200',
        'weight_grams' => 1000,
        'courier' => 'jne',
        'payload' => [
            ['name' => 'JNE', 'service' => 'REG', 'description' => 'Reguler', 'cost' => 18000, 'etd' => '2-3'],
        ],
        'expires_at' => now()->subDay(),
    ]);

    Http::fake([
        'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => Http::response([
            'meta' => ['status' => 'error', 'message' => 'upstream down'],
        ], 500),
    ]);

    $service = app(ShippingRateService::class);

    // 3 failures on different destinations trigger repeated-failure DB notification
    $service->getRates('6186', '301', 1000, 'jne');
    $service->getRates('6186', '302', 1000, 'jne');
    $service->getRates('6186', '303', 1000, 'jne');

    // Stale fallback triggers warning DB notification and returns stale_fallback status via controller
    $staleResponse = $this->postJson('/api/rajaongkir/cost', [
        'destination' => 200,
        'weight' => 1000,
    ])->assertOk();

    expect($staleResponse->json('status'))->toBe(ShippingQuoteResult::STATUS_STALE_FALLBACK)
        ->and($staleResponse->json('options'))->toHaveCount(1);

    $notifications = $admin->fresh()->notifications;
    expect($notifications)->toHaveCount(2);
});

test('admin recalculateShipping action in EditOrder updates totals and shows warning on stale fallback', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    $product = Product::query()->create([
        'slug' => 'gamis-test-ongkir',
        'name' => ['id' => 'Gamis Test'],
        'weight' => 500,
    ]);

    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'ONGKIR-001',
        'name' => ['id' => 'Default'],
        'price' => 200000,
        'stock_on_hand' => 10,
        'weight' => 500,
    ]);

    $order = Order::query()->create([
        'code' => 'ORD-TEST-ONGKIR-1',
        'state' => OrderState::AwaitingPayment,
        'customer_email' => 'budi@example.com',
        'customer_name' => 'Budi',
        'subtotal' => 200000,
        'discount_total' => 0,
        'shipping_total' => 10000,
        'tax_total' => 0,
        'grand_total' => 210000,
        'shipping_courier' => 'jne',
        'shipping_service' => 'REG',
        'shipping_address' => [
            'recipient_name' => 'Budi',
            'rajaongkir_destination_id' => 200,
        ],
    ]);

    OrderItem::query()->create([
        'order_id' => $order->id,
        'product_variant_id' => $variant->id,
        'product_name' => 'Gamis Test',
        'variant_name' => 'Default',
        'sku' => 'ONGKIR-001',
        'quantity' => 2,
        'unit_price' => 200000,
        'line_total' => 400000,
    ]);

    ShippingRateCache::query()->create([
        'cache_key' => ShippingRateService::cacheKey('6186', '200', 1000, 'jne'),
        'origin_id' => '6186',
        'destination_id' => '200',
        'weight_grams' => 1000,
        'courier' => 'jne',
        'payload' => [
            ['name' => 'JNE', 'service' => 'REG', 'description' => 'Reguler', 'cost' => 22000, 'etd' => '2-3'],
        ],
        'expires_at' => now()->subDay(),
    ]);

    Http::fake([
        'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => Http::response([], 500),
    ]);

    Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('recalculateShipping')
        ->assertNotified('Ongkir Diperbarui (Data Cache Cadangan)');

    $order->refresh();
    expect($order->shipping_total)->toBe(22000)
        ->and($order->grand_total)->toBe(222000);
});
