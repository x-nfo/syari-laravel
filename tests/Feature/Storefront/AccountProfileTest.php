<?php

use App\Models\Address;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

function addressPayload(array $overrides = []): array
{
    return [
        'full_name' => 'Karima Customer',
        'phone' => '081234567890',
        'street_line1' => 'Jl. Merdeka No. 1',
        'street_line2' => 'Patokan depan masjid',
        'city' => 'Bandung',
        'province' => 'Jawa Barat',
        'postal_code' => '40111',
        'rajaongkir_destination_id' => '1234',
        ...$overrides,
    ];
}

test('customer can update profile details', function (): void {
    $user = User::factory()->create(['name' => 'Old Name']);

    $this->actingAs($user)
        ->patch('/id/account/profile', [
            'first_name' => 'Karima',
            'last_name' => 'Purbasari',
            'phone' => '081298765432',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $user->refresh();

    expect($user->first_name)->toBe('Karima')
        ->and($user->last_name)->toBe('Purbasari')
        ->and($user->name)->toBe('Karima Purbasari')
        ->and($user->phone)->toBe('081298765432');
});

test('customer needs their current password to change email', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->from('/id/account')
        ->patch('/id/account/email', [
            'email' => 'new-address@example.com',
            'current_password' => 'wrong-password',
        ])
        ->assertSessionHasErrors('current_password');

    expect($user->refresh()->email)->not->toBe('new-address@example.com');

    $this->actingAs($user)
        ->patch('/id/account/email', [
            'email' => 'new-address@example.com',
            'current_password' => 'password',
        ])
        ->assertSessionHasNoErrors();

    $user->refresh();

    expect($user->email)->toBe('new-address@example.com')
        ->and($user->email_verified_at)->toBeNull();

    Notification::assertSentTo($user, VerifyEmail::class);
});

test('customer can change password', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put('/id/account/password', [
            'current_password' => 'password',
            'password' => 'new-secret-password',
            'password_confirmation' => 'new-secret-password',
        ])
        ->assertSessionHasNoErrors();

    expect(Hash::check('new-secret-password', $user->refresh()->password))->toBeTrue();
});

test('first address becomes the default shipping and billing address', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/id/account/addresses', addressPayload())
        ->assertSessionHasNoErrors();

    $address = $user->addresses()->firstOrFail();

    expect($address->country_code)->toBe('ID')
        ->and($address->is_default_shipping)->toBeTrue()
        ->and($address->is_default_billing)->toBeTrue();
});

test('customer can update and remove their own address', function (): void {
    $user = User::factory()->create();
    $address = Address::query()->create([
        'user_id' => $user->id,
        ...addressPayload(),
        'country_code' => 'ID',
        'is_default_shipping' => true,
        'is_default_billing' => true,
    ]);

    $this->actingAs($user)
        ->patch("/id/account/addresses/{$address->id}", addressPayload(['city' => 'Jakarta']))
        ->assertSessionHasNoErrors();

    expect($address->refresh()->city)->toBe('Jakarta');

    $this->actingAs($user)
        ->delete("/id/account/addresses/{$address->id}")
        ->assertSessionHasNoErrors();

    expect($address->fresh())->toBeNull();
});

test('customer cannot modify another customer address', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $address = Address::query()->create([
        'user_id' => $owner->id,
        ...addressPayload(),
        'country_code' => 'ID',
    ]);

    $this->actingAs($intruder)
        ->patch("/id/account/addresses/{$address->id}", addressPayload(['city' => 'Surabaya']))
        ->assertNotFound();

    $this->actingAs($intruder)
        ->delete("/id/account/addresses/{$address->id}")
        ->assertNotFound();

    expect($address->refresh()->city)->toBe('Bandung');
});

test('setting a default address unsets the previous default', function (): void {
    $user = User::factory()->create();
    $first = Address::query()->create([
        'user_id' => $user->id,
        ...addressPayload(),
        'country_code' => 'ID',
        'is_default_shipping' => true,
        'is_default_billing' => true,
    ]);
    $second = Address::query()->create([
        'user_id' => $user->id,
        ...addressPayload(['full_name' => 'Second Address']),
        'country_code' => 'ID',
    ]);

    $this->actingAs($user)
        ->patch("/id/account/addresses/{$second->id}/default", ['type' => 'shipping'])
        ->assertSessionHasNoErrors();

    expect($first->refresh()->is_default_shipping)->toBeFalse()
        ->and($second->refresh()->is_default_shipping)->toBeTrue()
        ->and($second->is_default_billing)->toBeFalse();
});

test('deleting the default address promotes a replacement', function (): void {
    $user = User::factory()->create();
    $first = Address::query()->create([
        'user_id' => $user->id,
        ...addressPayload(),
        'country_code' => 'ID',
        'is_default_shipping' => true,
        'is_default_billing' => true,
    ]);
    $second = Address::query()->create([
        'user_id' => $user->id,
        ...addressPayload(['full_name' => 'Second Address']),
        'country_code' => 'ID',
    ]);

    $this->actingAs($user)
        ->delete("/id/account/addresses/{$first->id}")
        ->assertSessionHasNoErrors();

    expect($second->refresh()->is_default_shipping)->toBeTrue()
        ->and($second->is_default_billing)->toBeTrue();
});

test('address requires a rajaongkir destination and persists it', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/id/account/addresses', addressPayload(['rajaongkir_destination_id' => '']))
        ->assertSessionHasErrors('rajaongkir_destination_id');

    expect($user->addresses()->count())->toBe(0);

    $this->actingAs($user)
        ->post('/id/account/addresses', addressPayload(['rajaongkir_destination_id' => '5678']))
        ->assertSessionHasNoErrors();

    expect($user->addresses()->firstOrFail()->rajaongkir_destination_id)->toBe('5678');
});

test('customer cannot set another customer address as default', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $address = Address::query()->create([
        'user_id' => $owner->id,
        ...addressPayload(),
        'country_code' => 'ID',
    ]);

    $this->actingAs($intruder)
        ->patch("/id/account/addresses/{$address->id}/default", ['type' => 'shipping'])
        ->assertNotFound();

    expect($address->refresh()->is_default_shipping)->toBeFalse();
});

test('account page exposes destination id and flags legacy addresses', function (): void {
    $user = User::factory()->create();
    Address::query()->create(['user_id' => $user->id, ...addressPayload(), 'country_code' => 'ID']);
    Address::query()->create([
        'user_id' => $user->id,
        ...addressPayload(['rajaongkir_destination_id' => null]),
        'country_code' => 'ID',
    ]);

    $this->actingAs($user)
        ->get('/id/account')
        ->assertInertia(fn ($page) => $page
            ->has('addresses', 2)
            ->where('addresses.0.needs_region', true)
            ->where('addresses.1.needs_region', false));
});

test('customer can update a legacy address without a rajaongkir destination', function (): void {
    $user = User::factory()->create();
    $address = Address::query()->create([
        'user_id' => $user->id,
        ...addressPayload(['rajaongkir_destination_id' => null]),
        'country_code' => 'ID',
    ]);

    $this->actingAs($user)
        ->patch("/id/account/addresses/{$address->id}", addressPayload([
            'street_line1' => 'Jl. Asia Afrika No. 10',
            'rajaongkir_destination_id' => '',
        ]))
        ->assertSessionHasNoErrors();

    expect($address->refresh()->street_line1)->toBe('Jl. Asia Afrika No. 10')
        ->and($address->rajaongkir_destination_id)->toBeNull();
});
