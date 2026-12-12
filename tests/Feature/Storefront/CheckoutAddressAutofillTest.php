<?php

use App\Models\Address;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

function checkoutAddress(User $user, array $overrides = []): Address
{
    return Address::query()->create([
        'user_id' => $user->id,
        'full_name' => 'Maryam',
        'phone' => '081234567890',
        'street_line1' => 'Jl. Kemang Selatan No. 5',
        'city' => 'Jakarta Selatan',
        'province' => 'DKI Jakarta',
        'postal_code' => '12730',
        'country_code' => 'ID',
        'rajaongkir_destination_id' => '12345',
        ...$overrides,
    ]);
}

function seedCartForCheckout($test): void
{
    $product = Product::query()->create([
        'slug' => 'khimar-safiya',
        'name' => ['id' => 'Khimar Safiya', 'en' => 'Safiya Khimar'],
        'weight' => 300,
    ]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'SFY-01',
        'name' => ['id' => 'Hitam', 'en' => 'Black'],
        'price' => 185000,
        'stock_on_hand' => 5,
    ]);

    config()->set('services.rajaongkir.api_key', 'test-rajaongkir-key');
    config()->set('services.rajaongkir.origin_id', 6186);
    Http::fake([
        'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => Http::response([
            'meta' => ['code' => 200, 'status' => 'success', 'message' => 'ok'],
            'data' => [
                ['name' => 'JNE', 'service' => 'REG', 'description' => 'Reguler', 'cost' => 15000, 'etd' => '2-3 days'],
            ],
        ]),
    ]);

    $test->post('/api/cart/items', ['variant_id' => $variant->id, 'quantity' => 1])->assertRedirect();
}

function checkoutPayload(array $overrides = []): array
{
    return [
        'customer_name' => 'Maryam',
        'customer_email' => 'ignored@example.com',
        'customer_phone' => '081234567890',
        'street_line1' => 'Jl. Kemang Selatan No. 5',
        'city' => 'Jakarta Selatan',
        'province' => 'DKI Jakarta',
        'postal_code' => '12730',
        'rajaongkir_destination_id' => '12345',
        'shipping_courier' => 'jne',
        'shipping_service' => 'REG',
        ...$overrides,
    ];
}

test('checkout props include saved addresses with the default first', function (): void {
    Mail::fake();
    $user = User::factory()->create();
    $other = checkoutAddress($user, ['full_name' => 'Other', 'street_line1' => 'Jl. Lain']);
    $default = checkoutAddress($user, ['is_default_shipping' => true]);
    checkoutAddress(User::factory()->create(), ['full_name' => 'Stranger']);

    $this->actingAs($user);
    seedCartForCheckout($this);

    $this->get('/id/checkout')
        ->assertInertia(fn ($page) => $page
            ->component('storefront/checkout')
            ->has('addresses', 2)
            ->where('default_address.id', $default->id)
            ->where('addresses.0.id', $default->id)
            ->where('addresses.1.id', $other->id));
});

test('checkout falls back to the first address when none is default and handles legacy region', function (): void {
    Mail::fake();
    $user = User::factory()->create();
    $legacy = checkoutAddress($user, ['rajaongkir_destination_id' => null]);

    $this->actingAs($user);
    seedCartForCheckout($this);

    $this->get('/id/checkout')
        ->assertInertia(fn ($page) => $page
            ->where('default_address.id', $legacy->id)
            ->where('default_address.needs_region', true));
});

test('guest checkout has no saved addresses', function (): void {
    Mail::fake();
    seedCartForCheckout($this);

    $this->get('/id/checkout')
        ->assertInertia(fn ($page) => $page->has('addresses', 0)->where('default_address', null));
});

test('placing an order with a saved address snapshots it and later profile edits do not change the order', function (): void {
    Mail::fake();
    $user = User::factory()->create();
    $address = checkoutAddress($user, ['is_default_shipping' => true]);

    $this->actingAs($user);
    seedCartForCheckout($this);

    $this->post('/id/checkout', checkoutPayload(['address_id' => $address->id]))->assertSessionHasNoErrors();

    $order = Order::query()->where('user_id', $user->id)->firstOrFail();
    expect($order->shipping_address['city'])->toBe('Jakarta Selatan')
        ->and($order->shipping_address['rajaongkir_destination_id'])->toBe('12345');

    $this->patch("/id/account/addresses/{$address->id}", [
        'full_name' => 'Maryam',
        'street_line1' => 'Jl. Baru 1',
        'city' => 'Bandung',
        'province' => 'Jawa Barat',
        'postal_code' => '40111',
        'rajaongkir_destination_id' => '999',
    ])->assertSessionHasNoErrors();

    expect($order->refresh()->shipping_address['city'])->toBe('Jakarta Selatan')
        ->and($order->shipping_address['street_line1'])->toBe('Jl. Kemang Selatan No. 5');
});

test('manual checkout address does not overwrite saved address and is saved only on request', function (): void {
    Mail::fake();
    $user = User::factory()->create();
    $address = checkoutAddress($user, ['is_default_shipping' => true]);

    $this->actingAs($user);
    seedCartForCheckout($this);

    $this->post('/id/checkout', checkoutPayload([
        'street_line1' => 'Jl. Tujuan Lain 9',
        'city' => 'Surabaya',
        'rajaongkir_destination_id' => '777',
    ]))->assertSessionHasNoErrors();

    expect($user->addresses()->count())->toBe(1)
        ->and($address->refresh()->city)->toBe('Jakarta Selatan');
});

test('save_address creates a new address without touching the existing default', function (): void {
    Mail::fake();
    $user = User::factory()->create();
    $address = checkoutAddress($user, ['is_default_shipping' => true]);

    $this->actingAs($user);
    seedCartForCheckout($this);

    $this->post('/id/checkout', checkoutPayload([
        'street_line1' => 'Jl. Tujuan Lain 9',
        'city' => 'Surabaya',
        'rajaongkir_destination_id' => '777',
        'save_address' => true,
    ]))->assertSessionHasNoErrors();

    $saved = $user->addresses()->where('rajaongkir_destination_id', '777')->firstOrFail();
    expect($user->addresses()->count())->toBe(2)
        ->and($saved->is_default_shipping)->toBeFalse()
        ->and($address->refresh()->is_default_shipping)->toBeTrue();
});

test('checkout completes a legacy address destination but never overwrites a complete one', function (): void {
    Mail::fake();
    $user = User::factory()->create();
    $legacy = checkoutAddress($user, ['rajaongkir_destination_id' => null]);

    $this->actingAs($user);
    seedCartForCheckout($this);

    $this->post('/id/checkout', checkoutPayload(['address_id' => $legacy->id, 'rajaongkir_destination_id' => '4242']))
        ->assertSessionHasNoErrors();

    expect($legacy->refresh()->rajaongkir_destination_id)->toBe('4242');
});

test('checkout rejects an address_id owned by another user', function (): void {
    Mail::fake();
    $user = User::factory()->create();
    $foreign = checkoutAddress(User::factory()->create());

    $this->actingAs($user);
    seedCartForCheckout($this);

    $this->post('/id/checkout', checkoutPayload(['address_id' => $foreign->id]))
        ->assertSessionHasErrors('address_id');

    expect(Order::query()->count())->toBe(0);
});
