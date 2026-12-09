<?php

use App\Enums\OrderState;
use App\Enums\UserRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

function partialOrderHeaders(): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (app(HandleInertiaRequests::class)->version(request()) ?? ''),
        'X-Inertia-Partial-Component' => 'storefront/checkout-confirmation',
        'X-Inertia-Partial-Data' => 'order',
    ];
}

function makeConfirmationOrder(array $overrides = []): Order
{
    return Order::query()->create(array_merge([
        'code' => 'KRM-LIVE-'.strtoupper(bin2hex(random_bytes(4))),
        'session_id' => 'session-'.bin2hex(random_bytes(4)),
        'customer_email' => 'buyer@example.com',
        'customer_name' => 'Buyer Name',
        'state' => OrderState::AwaitingPayment,
        'shipping_address' => [
            'full_name' => 'Buyer Name',
            'street_line1' => 'Jl. Melati No. 10',
            'city' => 'Jakarta',
            'country_code' => 'ID',
        ],
        'subtotal' => 200000,
        'shipping_total' => 20000,
        'grand_total' => 220000,
        'placed_at' => now(),
        'payment_expires_at' => now()->addHours(24),
    ], $overrides));
}

test('partial reload on checkout confirmation returns only order prop and reflects latest status', function (): void {
    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $order = makeConfirmationOrder([
        'user_id' => $customer->id,
        'customer_email' => $customer->email,
        'state' => OrderState::PaymentSubmitted,
        'payment_receipt_path' => 'receipts/test.jpg',
    ]);

    $response = $this->actingAs($customer)
        ->withHeaders(partialOrderHeaders())
        ->get("/id/checkout/confirmation/{$order->code}");

    $response->assertOk();

    $payload = $response->json();

    expect($payload['component'])->toBe('storefront/checkout-confirmation')
        ->and(array_keys($payload['props']))->toBe(['errors', 'order'])
        ->and($payload['props']['order']['code'])->toBe($order->code)
        ->and($payload['props']['order']['state'])->toBe(OrderState::PaymentSubmitted->value);

    // Simulate admin verifying payment in the background.
    $order->update([
        'state' => OrderState::Paid,
        'paid_at' => now(),
    ]);

    $updatedResponse = $this->actingAs($customer)
        ->withHeaders(partialOrderHeaders())
        ->get("/id/checkout/confirmation/{$order->code}");

    $updatedResponse->assertOk();

    expect($updatedResponse->json('props.order.state'))->toBe(OrderState::Paid->value)
        ->and($updatedResponse->json('props.order.state_label'))->toBe('Pembayaran Terverifikasi');
});

test('partial reload on checkout confirmation enforces OrderAccessService security for guests and non-owners', function (): void {
    $owner = User::factory()->create(['role' => UserRole::Customer]);
    $otherUser = User::factory()->create(['role' => UserRole::Customer]);
    $order = makeConfirmationOrder([
        'user_id' => $owner->id,
        'customer_email' => $owner->email,
    ]);

    $partialHeaders = partialOrderHeaders();

    // Unauthenticated guest without session ownership or tracking grant is redirected.
    $this->withHeaders($partialHeaders)
        ->get("/id/checkout/confirmation/{$order->code}")
        ->assertRedirect(route('storefront.track-order', ['lang' => 'id', 'code' => $order->code], false));

    // Signed-in non-owner gets 403.
    $this->actingAs($otherUser)
        ->withHeaders($partialHeaders)
        ->get("/id/checkout/confirmation/{$order->code}")
        ->assertForbidden();

    // Guest with signed URL is granted read access on partial reload.
    $signedUrl = URL::signedRoute('storefront.checkout.confirmation', [
        'lang' => 'id',
        'orderCode' => $order->code,
    ]);

    $this->withHeaders($partialHeaders)
        ->get($signedUrl)
        ->assertOk()
        ->assertJsonPath('props.order.code', $order->code);
});

test('confirmation response marks unpaid order as expired in real time when payment_expires_at has passed before cron runs', function (): void {
    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $order = makeConfirmationOrder([
        'user_id' => $customer->id,
        'customer_email' => $customer->email,
        'state' => OrderState::AwaitingPayment,
        'payment_receipt_path' => null,
        'payment_expires_at' => now()->subMinutes(Order::PAYMENT_GRACE_MINUTES + 2),
    ]);

    // Partial reload (ID locale).
    $idResponse = $this->actingAs($customer)
        ->withHeaders(partialOrderHeaders())
        ->get("/id/checkout/confirmation/{$order->code}");

    $idResponse->assertOk()
        ->assertJsonPath('props.order.is_payment_expired', true)
        ->assertJsonPath('props.order.can_upload_receipt', false)
        ->assertJsonPath('props.order.state_label', 'Kedaluwarsa');

    // Full load (EN locale).
    $this->flushHeaders()
        ->actingAs($customer)
        ->get("/en/checkout/confirmation/{$order->code}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('storefront/checkout-confirmation')
            ->where('order.is_payment_expired', true)
            ->where('order.can_upload_receipt', false)
            ->where('order.state_label', 'Payment Expired'));
});
