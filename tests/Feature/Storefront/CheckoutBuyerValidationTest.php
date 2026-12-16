<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

function seedCartForBuyerValidation($test): void
{
    $product = Product::query()->create([
        'slug' => 'gamis-nadira',
        'name' => ['id' => 'Gamis Nadira', 'en' => 'Nadira Dress'],
        'weight' => 400,
    ]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'NDR-01',
        'name' => ['id' => 'Cream', 'en' => 'Cream'],
        'price' => 250000,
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

function validCheckoutPayload(array $overrides = []): array
{
    return [
        'customer_name' => 'Fatimah Zahra',
        'customer_email' => 'fatimah@example.com',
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

it('rejects empty or whitespace-only required buyer fields when HTML5 required is bypassed', function (string $field, string $emptyValue) {
    Mail::fake();
    seedCartForBuyerValidation($this);

    $response = $this->from('/id/checkout')
        ->post('/id/checkout', validCheckoutPayload([$field => $emptyValue]));

    $response->assertRedirect('/id/checkout')
        ->assertSessionHasErrors($field);

    expect(Order::query()->count())->toBe(0);
})->with([
    'customer_name empty' => ['customer_name', ''],
    'customer_name whitespace' => ['customer_name', '   '],
    'customer_email empty' => ['customer_email', ''],
    'customer_email whitespace' => ['customer_email', '   '],
    'customer_phone empty' => ['customer_phone', ''],
    'customer_phone whitespace' => ['customer_phone', '   '],
    'street_line1 empty' => ['street_line1', ''],
    'street_line1 whitespace' => ['street_line1', '   '],
    'city empty' => ['city', ''],
    'city whitespace' => ['city', '   '],
    'postal_code empty' => ['postal_code', ''],
    'postal_code whitespace' => ['postal_code', '   '],
]);

it('rejects invalid email, non-digit phone, array payloads, and below-min lengths on checkout', function (string $field, mixed $invalidValue) {
    Mail::fake();
    seedCartForBuyerValidation($this);

    $response = $this->from('/id/checkout')
        ->post('/id/checkout', validCheckoutPayload([$field => $invalidValue]));

    $response->assertRedirect('/id/checkout')
        ->assertSessionHasErrors($field);

    expect(Order::query()->count())->toBe(0);
})->with([
    'invalid email' => ['customer_email', 'bukan-email'],
    'phone too short' => ['customer_phone', '123'],
    'phone with letters' => ['customer_phone', 'abc-not-phone'],
    'phone symbols only' => ['customer_phone', '------'],
    'phone mixed symbols under 6 digits' => ['customer_phone', '+62-123'],
    'customer_name below min' => ['customer_name', 'A'],
    'street_line1 below min' => ['street_line1', 'Jl.1'],
    'city below min' => ['city', 'J'],
    'postal_code below min' => ['postal_code', '12'],
    'customer_name array payload' => ['customer_name', ['Fatimah']],
]);

it('trims buyer fields and accepts dotted phone numbers on valid checkout', function () {
    Mail::fake();
    seedCartForBuyerValidation($this);

    $this->from('/id/checkout')
        ->post('/id/checkout', validCheckoutPayload([
            'customer_name' => '  Fatimah Zahra  ',
            'customer_phone' => ' 0812.3456.7890 ',
            'street_line1' => '  Jl. Kemang Selatan No. 5  ',
            'city' => '  Jakarta Selatan  ',
            'postal_code' => ' 12730 ',
        ]))
        ->assertRedirect();

    $order = Order::query()->first();
    expect($order)->not->toBeNull()
        ->and($order->customer_name)->toBe('Fatimah Zahra')
        ->and($order->customer_phone)->toBe('0812.3456.7890')
        ->and($order->shipping_address['street_line1'])->toBe('Jl. Kemang Selatan No. 5')
        ->and($order->shipping_address['city'])->toBe('Jakarta Selatan')
        ->and($order->shipping_address['postal_code'])->toBe('12730');
});

it('rejects empty customer_email or customer_name even for authenticated users', function (string $field) {
    Mail::fake();
    $user = User::factory()->create(['email' => 'member@example.com']);
    $this->actingAs($user);
    seedCartForBuyerValidation($this);

    $response = $this->from('/id/checkout')
        ->post('/id/checkout', validCheckoutPayload([$field => '']));

    $response->assertRedirect('/id/checkout')
        ->assertSessionHasErrors($field);

    expect(Order::query()->count())->toBe(0);
})->with([
    'customer_email',
    'customer_name',
    'customer_phone',
]);

it('returns English validation messages when checkout locale is en', function () {
    Mail::fake();
    seedCartForBuyerValidation($this);

    $this->from('/en/checkout')
        ->post('/en/checkout', validCheckoutPayload(['customer_name' => '']))
        ->assertRedirect('/en/checkout')
        ->assertSessionHasErrors(['customer_name' => 'Full name is required.']);
});
