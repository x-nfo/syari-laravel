<?php

use App\Enums\OrderState;
use App\Enums\UserRole;
use App\Events\OrderRefunded;
use App\Filament\Resources\Orders\OrderResource;
use App\Mail\AdminPaymentReceiptMail;
use App\Mail\AwaitingPaymentMail;
use App\Mail\OrderDeliveredMail;
use App\Mail\OrderShippedMail;
use App\Mail\PaymentReceiptRejectedMail;
use App\Mail\PaymentReceivedMail;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\BankTransferService;
use App\Services\CancelOrderAction;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderTransitionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

function createPlacedTestOrder(User $customer, int $stock = 10, int $quantity = 2): array
{
    $product = Product::query()->create([
        'slug' => 'gamis-fsm-'.uniqid(),
        'name' => ['id' => 'Gamis FSM', 'en' => 'FSM Dress'],
    ]);

    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'FSM-'.strtoupper(substr(uniqid(), -6)),
        'name' => ['id' => 'Size M', 'en' => 'Size M'],
        'price' => 300000,
        'stock_on_hand' => $stock,
        'track_inventory' => true,
    ]);

    $cartService = app(CartService::class);
    $cart = $cartService->resolve($customer, null);
    $cartService->addItem($cart, $variant, $quantity);
    $cartService->setShipping($cart, '6186', 'jne', 'REG', 20000, '2-3 hari');

    $order = app(CheckoutService::class)->placeOrder($cart, [
        'customer_email' => $customer->email,
        'customer_name' => $customer->name,
        'customer_phone' => '08123456789',
        'shipping_address' => ['street_line1' => 'Jl. Raya Karima', 'city' => 'Jakarta'],
        'locale' => 'id',
    ], $customer);

    return [$order, $variant];
}

test('full order lifecycle enforces valid transitions, populates all timestamps, records audit history, and queues emails', function (): void {
    Mail::fake();
    Storage::fake('public');

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    [$order] = createPlacedTestOrder($customer);

    $bankTransfer = app(BankTransferService::class);
    $transitions = app(OrderTransitionService::class);

    expect($order->state)->toBe(OrderState::AwaitingPayment)
        ->and($order->placed_at)->not->toBeNull();
    Mail::assertQueued(AwaitingPaymentMail::class);

    // Upload receipt -> PaymentSubmitted
    $order = $bankTransfer->uploadReceipt($order, UploadedFile::fake()->image('bukti-1.jpg'), 'public', $customer);
    expect($order->state)->toBe(OrderState::PaymentSubmitted)
        ->and($order->payment_receipt_uploaded_at)->not->toBeNull();
    Mail::assertQueued(AdminPaymentReceiptMail::class);

    // Reject receipt -> returns to AwaitingPayment, clears file, stores reason, queues email
    $oldPath = (string) $order->payment_receipt_path;
    $order = $transitions->rejectPaymentReceipt($order, 'Nominal transfer kurang Rp 10.000', $admin);
    expect($order->state)->toBe(OrderState::AwaitingPayment)
        ->and($order->payment_receipt_path)->toBeNull()
        ->and($order->payment_rejection_reason)->toBe('Nominal transfer kurang Rp 10.000');
    Storage::disk('public')->assertMissing($oldPath);
    Mail::assertQueued(PaymentReceiptRejectedMail::class, fn (PaymentReceiptRejectedMail $mail): bool => $mail->hasTo($customer->email) && str_contains($mail->render(), 'Nominal transfer kurang Rp 10.000'));

    // Re-upload receipt -> clears rejection reason
    $order = $bankTransfer->uploadReceipt($order, UploadedFile::fake()->image('bukti-2.jpg'), 'public', $customer);
    expect($order->state)->toBe(OrderState::PaymentSubmitted)
        ->and($order->payment_rejection_reason)->toBeNull();

    // Verify payment -> Paid
    $order = $bankTransfer->verifyPayment($order, $admin);
    expect($order->state)->toBe(OrderState::Paid)
        ->and($order->paid_at)->not->toBeNull();
    Mail::assertQueued(PaymentReceivedMail::class);

    // Cannot double-verify payment
    expect(fn () => $bankTransfer->verifyPayment($order, $admin))
        ->toThrow(DomainException::class);

    // Start processing -> Processing
    $order = $transitions->markProcessing($order, $admin);
    expect($order->state)->toBe(OrderState::Processing)
        ->and($order->processing_at)->not->toBeNull();

    // Cannot ship without tracking number
    expect(fn () => $transitions->markShipped($order, '   ', actor: $admin))
        ->toThrow(DomainException::class, 'Nomor resi pengiriman wajib diisi');

    // Ship with tracking number -> Shipped
    $order = $transitions->markShipped($order, 'JNE1234567890', 'jne', 'YES', $admin);
    expect($order->state)->toBe(OrderState::Shipped)
        ->and($order->shipping_tracking_number)->toBe('JNE1234567890')
        ->and($order->shipping_service)->toBe('YES')
        ->and($order->shipped_at)->not->toBeNull();
    Mail::assertQueued(OrderShippedMail::class, fn (OrderShippedMail $mail): bool => $mail->hasTo($customer->email) && str_contains($mail->render(), 'JNE1234567890'));

    // Admin CANNOT cancel an already shipped order
    expect(fn () => app(CancelOrderAction::class)->execute($order, actor: $admin, reason: 'Salah kirim', byAdmin: true))
        ->toThrow(DomainException::class, 'Order cannot be cancelled in state: shipped');

    // Mark delivered -> Delivered
    $order = $transitions->markDelivered($order, actor: $admin, byAdmin: true);
    expect($order->state)->toBe(OrderState::Delivered)
        ->and($order->delivered_at)->not->toBeNull();
    Mail::assertQueued(OrderDeliveredMail::class, fn (OrderDeliveredMail $mail): bool => $mail->hasTo($customer->email));

    // Audit trail recorded all 8 transitions in order
    $histories = OrderStatusHistory::query()
        ->where('order_id', $order->id)
        ->orderBy('id')
        ->get();

    expect($histories)->toHaveCount(8)
        ->and($histories->pluck('to_state')->map(fn (OrderState $s): string => $s->value)->all())->toBe([
            'awaiting_payment',
            'payment_submitted',
            'awaiting_payment',
            'payment_submitted',
            'paid',
            'processing',
            'shipped',
            'delivered',
        ]);
});

test('invalid state machine skips are rejected', function (): void {
    Mail::fake();
    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    [$order] = createPlacedTestOrder($customer);

    $transitions = app(OrderTransitionService::class);

    // Cannot skip straight from AwaitingPayment to Processing, Shipped, Delivered, or Refunded
    expect(fn () => $transitions->markProcessing($order, $admin))->toThrow(DomainException::class);
    expect(fn () => $transitions->markShipped($order, 'RESI001', actor: $admin))->toThrow(DomainException::class);
    expect(fn () => $transitions->markDelivered($order, actor: $admin, byAdmin: true))->toThrow(DomainException::class);
    expect(fn () => $transitions->markRefunded($order, $admin))->toThrow(DomainException::class);

    // Paid cannot jump straight to Shipped without Processing
    $paid = app(BankTransferService::class)->verifyPayment($order, $admin);
    expect(fn () => $transitions->markShipped($paid, 'RESI001', actor: $admin))->toThrow(DomainException::class);
});

test('paid cancelled order can be marked refunded while unpaid cancelled order cannot', function (): void {
    Mail::fake();
    Event::fake([OrderRefunded::class]);

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    // Paid -> Cancelled -> Refunded
    [$paidOrder, $variant] = createPlacedTestOrder($customer, stock: 5, quantity: 2);
    expect($variant->refresh()->stock_on_hand)->toBe(3);

    $paidOrder = app(BankTransferService::class)->verifyPayment($paidOrder, $admin);
    $cancelledPaid = app(CancelOrderAction::class)->execute($paidOrder, actor: $admin, reason: 'Stok rusak saat QC', byAdmin: true);

    expect($cancelledPaid->state)->toBe(OrderState::Cancelled)
        ->and($cancelledPaid->needsRefund())->toBeTrue()
        ->and($cancelledPaid->canBeRefunded())->toBeTrue()
        ->and($variant->refresh()->stock_on_hand)->toBe(5);

    $refunded = app(OrderTransitionService::class)->markRefunded($cancelledPaid, $admin, 'Refund BSI #RF-9901');
    expect($refunded->state)->toBe(OrderState::Refunded)
        ->and($refunded->refunded_at)->not->toBeNull()
        ->and($refunded->needsRefund())->toBeFalse();
    Event::assertDispatched(OrderRefunded::class);

    // Unpaid -> Cancelled CANNOT be marked Refunded
    [$unpaidOrder] = createPlacedTestOrder($customer, stock: 5, quantity: 1);
    $cancelledUnpaid = app(CancelOrderAction::class)->execute($unpaidOrder, actor: $admin, reason: 'Expired', byAdmin: true);

    expect($cancelledUnpaid->needsRefund())->toBeFalse()
        ->and($cancelledUnpaid->canBeRefunded())->toBeFalse();
    expect(fn () => app(OrderTransitionService::class)->markRefunded($cancelledUnpaid, $admin))
        ->toThrow(DomainException::class);
});

test('customer cannot cancel unowned legacy order and can confirm delivery on own shipped order', function (): void {
    Mail::fake();

    $owner = User::factory()->create(['role' => UserRole::Customer]);
    $stranger = User::factory()->create(['role' => UserRole::Customer]);
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    // Unowned legacy order (user_id = null, session_id = null) MUST NOT be cancellable by strangers
    $legacyOrder = Order::query()->create([
        'code' => 'KRM-LEGACY012611280900',
        'user_id' => null,
        'session_id' => null,
        'customer_email' => 'legacy@example.com',
        'customer_name' => 'Legacy Buyer',
        'state' => OrderState::AwaitingPayment,
        'shipping_address' => ['city' => 'Jakarta'],
    ]);

    expect(fn () => app(CancelOrderAction::class)->execute($legacyOrder, $stranger, 'random-session'))
        ->toThrow(DomainException::class, 'Not authorized');

    // Owned shipped order can be confirmed delivered by owner via HTTP endpoint, not by stranger
    [$order] = createPlacedTestOrder($owner);
    $order = app(BankTransferService::class)->verifyPayment($order, $admin);
    $order = app(OrderTransitionService::class)->markProcessing($order, $admin);
    $order = app(OrderTransitionService::class)->markShipped($order, 'SICEPAT999', actor: $admin);

    $this->actingAs($stranger)
        ->post("/id/checkout/confirmation/{$order->code}/confirm-delivery")
        ->assertRedirect()
        ->assertSessionHas('error');
    expect($order->refresh()->state)->toBe(OrderState::Shipped);

    $this->actingAs($owner)
        ->post("/en/checkout/confirmation/{$order->code}/confirm-delivery")
        ->assertRedirect()
        ->assertSessionHas('success');
    expect($order->refresh()->state)->toBe(OrderState::Delivered)
        ->and($order->delivered_at)->not->toBeNull();

    // Localized English state labels render properly on storefront confirmation & account history
    $this->actingAs($owner)
        ->get("/en/checkout/confirmation/{$order->code}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('order.state', 'delivered')
            ->where('order.state_label', 'Delivered')
            ->where('order.shipping_tracking_number', 'SICEPAT999'));

    $this->actingAs($owner)
        ->get('/en/account/history')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('orders.0.state_label', 'Delivered'));
});

test('filament order resource disables manual creation and hard deletion and renders edit page cleanly', function (): void {
    Mail::fake();

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    [$order] = createPlacedTestOrder($customer);

    expect(OrderResource::canCreate())->toBeFalse()
        ->and(OrderResource::canDelete($order))->toBeFalse()
        ->and(OrderResource::canDeleteAny())->toBeFalse();

    $this->actingAs($admin)
        ->get("/admin/orders/{$order->id}/edit")
        ->assertOk()
        ->assertSee($order->code)
        ->assertSee('Riwayat Perubahan Status');
});
