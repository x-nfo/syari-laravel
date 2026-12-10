<?php

use App\Enums\UserRole;
use App\Filament\Pages\RajaOngkirShipping;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\CartService;
use App\Services\RajaOngkirService;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

test('rajaongkir calculates cart weight with variant override and 1000g fallback', function (): void {
    $productWithWeight = Product::query()->create([
        'slug' => 'gamis-berat',
        'name' => ['id' => 'Gamis Berat'],
        'weight' => 400,
    ]);

    $variantDefault = ProductVariant::query()->create([
        'product_id' => $productWithWeight->id,
        'sku' => 'WT-DEF',
        'name' => ['id' => 'Default'],
        'price' => 200000,
        'stock_on_hand' => 10,
        'weight' => 0,
    ]);

    $variantOverride = ProductVariant::query()->create([
        'product_id' => $productWithWeight->id,
        'sku' => 'WT-OVR',
        'name' => ['id' => 'Override'],
        'price' => 250000,
        'stock_on_hand' => 10,
        'weight' => 650,
    ]);

    $cartService = app(CartService::class);
    $rajaOngkir = app(RajaOngkirService::class);

    $emptyCart = $cartService->resolve(null, 'empty-weight-session');
    expect($rajaOngkir->calculateCartWeight($emptyCart))->toBe(1000);

    $cartService->addItem($emptyCart, $variantDefault, 2); // 2 * 400 = 800
    $cartService->addItem($emptyCart, $variantOverride, 1); // 1 * 650 = 650
    expect($rajaOngkir->calculateCartWeight($emptyCart->refresh()))->toBe(1450);
});

test('rajaongkir searches destinations and sorts courier costs ascending', function (): void {
    config()->set('services.rajaongkir.api_key', 'test-rajaongkir-key');
    config()->set('services.rajaongkir.origin_id', 6186);
    config()->set('services.rajaongkir.couriers', ['jne', 'sicepat']);

    Http::fake([
        'https://rajaongkir.komerce.id/api/v1/destination/domestic-destination*' => Http::response([
            'meta' => ['code' => 200, 'status' => 'success', 'message' => 'ok'],
            'data' => [
                ['id' => 6186, 'label' => 'KEMANG, MAMPANG PRAPATAN, JAKARTA SELATAN'],
            ],
        ]),
        'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => Http::sequence()
            ->push([
                'meta' => ['code' => 200, 'status' => 'success', 'message' => 'ok'],
                'data' => [
                    ['name' => 'JNE', 'service' => 'YES', 'description' => 'Yakin Esok Sampai', 'cost' => 32000, 'etd' => '1 day'],
                    ['name' => 'JNE', 'service' => 'REG', 'description' => 'Layanan Reguler', 'cost' => 18000, 'etd' => '2-3 days'],
                ],
            ])
            ->push([
                'meta' => ['code' => 200, 'status' => 'success', 'message' => 'ok'],
                'data' => [
                    ['name' => 'SiCepat', 'service' => 'REG', 'description' => 'Reguler', 'cost' => 15000, 'etd' => '1-2 days'],
                ],
            ]),
    ]);

    $service = app(RajaOngkirService::class);

    $destinations = $service->searchDestinations('Kemang');
    expect($destinations)->toHaveCount(1)
        ->and($destinations[0]['id'])->toBe(6186);

    $options = $service->calculateAllCouriers(12345, 1000);
    expect($options)->toHaveCount(3)
        ->and($options[0]['courier_code'])->toBe('sicepat')
        ->and($options[0]['cost'])->toBe(15000)
        ->and($options[1]['courier_code'])->toBe('jne')
        ->and($options[1]['cost'])->toBe(18000)
        ->and($options[2]['cost'])->toBe(32000);
});

test('admin can enable and disable rajaongkir couriers and checkout cost calculation respects active couriers only', function (): void {
    config()->set('services.rajaongkir.api_key', 'test-rajaongkir-key');
    config()->set('services.rajaongkir.origin_id', 6186);
    config()->set('services.rajaongkir.couriers', ['jne', 'jnt', 'sicepat']);

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    $this->get('/admin/raja-ongkir-shipping')
        ->assertOk()
        ->assertSee('Pengaturan Kurir Aktif')
        ->assertSee('Simulasi Ongkir &amp; Cek Kode Lokasi', false);

    // Admin toggles off JNT and Sicepat, leaving only JNE & POS active, then saves
    Livewire::test(RajaOngkirShipping::class)
        ->assertSet('selectedCouriers', ['jne', 'jnt', 'sicepat'])
        ->call('toggleCourier', 'jnt')
        ->assertSee('Perubahan belum disimpan')
        ->call('resetCourierChanges')
        ->assertSet('selectedCouriers', ['jne', 'jnt', 'sicepat'])
        ->call('toggleCourier', 'jnt')
        ->call('toggleCourier', 'sicepat')
        ->call('toggleCourier', 'pos')
        ->call('saveCouriers')
        ->assertNotified('Pengaturan kurir aktif disimpan');

    expect(SiteSetting::current()->rajaongkir_couriers)->toBe(['jne', 'pos'])
        ->and(app(RajaOngkirService::class)->activeCouriers())->toBe(['jne', 'pos']);

    // Verify only JNE and POS requests are sent to RajaOngkir API
    Http::fake([
        'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => Http::sequence()
            ->push([
                'meta' => ['code' => 200, 'status' => 'success', 'message' => 'ok'],
                'data' => [
                    ['name' => 'JNE', 'service' => 'REG', 'description' => 'Reguler', 'cost' => 18000, 'etd' => '2-3 days'],
                ],
            ])
            ->push([
                'meta' => ['code' => 200, 'status' => 'success', 'message' => 'ok'],
                'data' => [
                    ['name' => 'POS Indonesia', 'service' => 'Pos Reguler', 'description' => 'Reguler', 'cost' => 16000, 'etd' => '3-4 days'],
                ],
            ]),
    ]);

    $response = $this->postJson('/api/rajaongkir/cost', [
        'destination' => 99999,
        'weight' => 1000,
    ])->assertOk();

    $options = $response->json('options');
    expect($options)->toHaveCount(2)
        ->and(array_column($options, 'courier_code'))->toBe(['pos', 'jne']);

    Http::assertSentCount(2);

    // Disabling all couriers persists empty array and makes 0 API calls
    Livewire::test(RajaOngkirShipping::class)
        ->call('disableAllCouriers')
        ->call('saveCouriers')
        ->assertNotified('Semua kurir dinonaktifkan');

    expect(app(RajaOngkirService::class)->activeCouriers())->toBe([])
        ->and(app(RajaOngkirService::class)->calculateAllCouriers(99999, 1000))->toBe([]);
});

test('rajaongkir does not retry or cache 429 rate-limit errors, caches successful destinations, and short-circuits courier cost loop', function (): void {
    config()->set('services.rajaongkir.api_key', 'test-rajaongkir-key');
    config()->set('services.rajaongkir.origin_id', 6186);
    config()->set('services.rajaongkir.couriers', ['jne', 'jnt', 'sicepat']);

    // 1. First destination call gets 429 -> must NOT retry (1 request) and must NOT poison cache
    Http::fake([
        'https://rajaongkir.komerce.id/api/v1/destination/domestic-destination*' => Http::sequence()
            ->push([
                'meta' => ['code' => 429, 'status' => 'error', 'message' => 'Daily limit exceeded'],
                'data' => null,
            ], 429)
            ->push([
                'meta' => ['code' => 200, 'status' => 'success', 'message' => 'ok'],
                'data' => [
                    ['id' => 17593, 'label' => 'BANDUNG KULON, KOTA BANDUNG, JAWA BARAT'],
                ],
            ], 200),
        'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => Http::response([
            'meta' => ['code' => 429, 'status' => 'error', 'message' => 'Daily limit exceeded'],
            'data' => null,
        ], 429),
    ]);

    $this->getJson('/api/rajaongkir/destinations?search=bandung')
        ->assertStatus(429)
        ->assertJsonPath('error_code', 'rate_limited')
        ->assertJsonPath('data', []);

    // Only 1 upstream HTTP call was made (no wasted retries on 429)
    Http::assertSentCount(1);

    // 2. Subsequent call succeeds immediately because 429 was NOT cached, and 3rd call hits cache
    $this->getJson('/api/rajaongkir/destinations?search=bandung')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', 17593);

    $this->getJson('/api/rajaongkir/destinations?search=bandung')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // Total calls so far: 1 (429) + 1 (200) + 0 (cached) = 2
    Http::assertSentCount(2);

    // 3. calculateAllCouriers short-circuits after first 429 instead of hitting all 3 couriers
    $this->postJson('/api/rajaongkir/cost', [
        'destination' => 17593,
        'weight' => 1000,
    ])
        ->assertStatus(429)
        ->assertJsonPath('error_code', 'rate_limited')
        ->assertJsonPath('options', []);

    // Only +1 upstream call (total 3, not 5)
    Http::assertSentCount(3);
});

test('destination search returning upstream 404 returns empty 200 data instead of 503', function (): void {
    config()->set('services.rajaongkir.key', 'test-api-key');

    Http::fake([
        'https://rajaongkir.komerce.id/api/v1/destination/domestic-destination*' => Http::response([
            'meta' => ['code' => 404, 'status' => 'error', 'message' => 'Domestic Destinations Data not found'],
            'data' => null,
        ], 404),
    ]);

    $this->getJson('/api/rajaongkir/destinations?search=122')
        ->assertOk()
        ->assertJsonPath('data', []);
});
