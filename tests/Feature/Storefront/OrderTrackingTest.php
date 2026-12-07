<?php

use App\Enums\OrderState;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function guestOrder(array $overrides = []): Order
{
    return Order::query()->create(array_merge([
        'code' => 'KRM-TRK-'.strtoupper(bin2hex(random_bytes(4))),
        'session_id' => 'original-session-'.bin2hex(random_bytes(4)),
        'customer_email' => 'track@example.com',
        'customer_name' => 'Track Guest',
        'state' => OrderState::AwaitingPayment,
        'shipping_address' => [
            'full_name' => 'Track Guest',
            'street_line1' => 'Jl. Lacak No. 1',
            'city' => 'Jakarta',
            'country_code' => 'ID',
        ],
        'subtotal' => 150000,
        'shipping_total' => 15000,
        'grand_total' => 165000,
        'placed_at' => now(),
    ], $overrides));
}

test('guest without the placing session is redirected to the tracking page instead of a dead-end 403', function (): void {
    $order = guestOrder();

    $this->get("/id/checkout/confirmation/{$order->code}")
        ->assertRedirect(route('storefront.track-order', ['lang' => 'id', 'code' => $order->code], false));
});

test('guest can reopen an order with code + email and regains full access', function (): void {
    $order = guestOrder();

    $this->get('/id/track-order')->assertOk();

    // Wrong email must not grant access and must not leak which field failed.
    $this->from('/id/track-order')
        ->post('/id/track-order', [
            'order_code' => $order->code,
            'email' => 'wrong@example.com',
        ])
        ->assertSessionHasErrors('order_code')
        ->assertRedirect('/id/track-order');

    $this->get("/id/checkout/confirmation/{$order->code}")
        ->assertRedirect(route('storefront.track-order', ['lang' => 'id', 'code' => $order->code], false));

    // Correct pair (case-insensitive email) grants access to the confirmation page with PII.
    $this->from('/id/track-order')
        ->post('/id/track-order', [
            'order_code' => strtolower($order->code),
            'email' => 'Track@Example.com',
        ])
        ->assertRedirect("/id/checkout/confirmation/{$order->code}");

    $this->get("/id/checkout/confirmation/{$order->code}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('storefront/checkout-confirmation')
            ->where('order.customer_email', 'track@example.com')
            ->where('order.can_upload_receipt', true));

    // The grant extends to write actions: a tracked guest can still cancel.
    $this->post("/id/checkout/confirmation/{$order->code}/cancel", [
        'cancel_reason' => 'Ingin mengubah produk atau ukuran',
    ])->assertRedirect();

    expect($order->refresh()->state)->toBe(OrderState::Cancelled);

    // The original placing session must NOT have been overwritten.
    expect($order->session_id)->toStartWith('original-session-');
});

test('tracked guest can confirm delivery of a shipped order', function (): void {
    $order = guestOrder([
        'state' => OrderState::Shipped,
        'paid_at' => now(),
        'shipped_at' => now(),
        'shipping_courier' => 'jne',
        'shipping_service' => 'REG',
    ]);

    $this->post('/id/track-order', [
        'order_code' => $order->code,
        'email' => 'track@example.com',
    ])->assertRedirect("/id/checkout/confirmation/{$order->code}");

    $this->post("/id/checkout/confirmation/{$order->code}/confirm-delivery")
        ->assertRedirect();

    expect($order->refresh()->state)->toBe(OrderState::Delivered);
});

test('orders attached to a registered account are never reachable through guest lookup', function (): void {
    $owner = User::query()->create([
        'name' => 'Owner',
        'email' => 'owner@example.com',
        'password' => bcrypt('password'),
    ]);

    $order = guestOrder([
        'user_id' => $owner->id,
        'customer_email' => 'owner@example.com',
        'session_id' => null,
    ]);

    $this->from('/id/track-order')
        ->post('/id/track-order', [
            'order_code' => $order->code,
            'email' => 'owner@example.com',
        ])
        ->assertSessionHasErrors('order_code');

    $this->get("/id/checkout/confirmation/{$order->code}")->assertRedirect();
});

test('orders auto-linked to a passwordless guest account are still trackable', function (): void {
    $shadow = User::query()->create([
        'name' => 'Shadow Guest',
        'email' => 'shadow@example.com',
        'password' => bcrypt('unusable-password'),
    ]);
    // has_password is not fillable: mirrors CheckoutService's shadow-account creation.
    $shadow->forceFill(['has_password' => false])->save();

    $order = guestOrder([
        'user_id' => $shadow->id,
        'customer_email' => 'shadow@example.com',
    ]);

    $this->post('/id/track-order', [
        'order_code' => $order->code,
        'email' => 'shadow@example.com',
    ])->assertRedirect("/id/checkout/confirmation/{$order->code}");

    $this->get("/id/checkout/confirmation/{$order->code}")->assertOk();
});

test('signed email links stay read-only: no PII, no action buttons', function (): void {
    $order = guestOrder(['state' => OrderState::Shipped, 'paid_at' => now()]);

    $signedUrl = URL::signedRoute('storefront.checkout.confirmation', [
        'lang' => 'id',
        'orderCode' => $order->code,
    ]);

    $this->get($signedUrl)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('storefront/checkout-confirmation')
            ->where('order.customer_email', null)
            ->where('order.customer_name', null)
            ->where('order.can_cancel', false)
            ->where('order.can_confirm_delivery', false));
});

test('legacy order codes with non-uppercase letters are still findable', function (): void {
    $order = guestOrder();
    $order->update(['code' => 'Krm-legacy-'.strtolower(substr($order->code, -6))]);

    $this->post('/id/track-order', [
        'order_code' => strtolower($order->refresh()->code),
        'email' => 'track@example.com',
    ])->assertRedirect("/id/checkout/confirmation/{$order->code}");
});

test('unknown order code gets the same generic error as a wrong email', function (): void {
    $this->from('/id/track-order')
        ->post('/id/track-order', [
            'order_code' => 'KRM-DOES-NOT-EXIST',
            'email' => 'track@example.com',
        ])
        ->assertSessionHasErrors('order_code');
});

test('guest lookup is rate limited per ip', function (): void {
    for ($i = 0; $i < 5; $i++) {
        $this->post('/id/track-order', [
            'order_code' => 'KRM-ANY',
            'email' => 'track@example.com',
        ]);
    }

    $this->post('/id/track-order', [
        'order_code' => 'KRM-ANY',
        'email' => 'track@example.com',
    ])->assertStatus(429);
});
