<?php

use App\Enums\OrderState;
use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Mail\AwaitingPaymentMail;
use App\Mail\OrderCancelledMail;
use App\Mail\PaymentReceiptRejectedMail;
use App\Mail\PaymentReminderMail;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SiteSetting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\BankTransferService;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\InventoryService;
use App\Services\OrderTransitionService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

function makeOrderForPaymentExpiry(
    ?User $customer = null,
    string $locale = 'id',
    int $stock = 10,
    int $quantity = 1,
    string $suffix = '1',
): array {
    $product = Product::query()->create([
        'slug' => "expiry-test-product-{$suffix}-".uniqid(),
        'name' => ['id' => 'Abaya Expiry', 'en' => 'Expiry Abaya'],
    ]);

    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'EXP-'.strtoupper(uniqid()),
        'name' => ['id' => 'Hitam / M', 'en' => 'Black / M'],
        'price' => 350000,
        'stock_on_hand' => $stock,
        'track_inventory' => true,
    ]);

    $sessionId = "expiry-session-{$suffix}-".uniqid();
    $cartService = app(CartService::class);
    $cart = $cartService->resolve($customer, $sessionId);
    $cartService->addItem($cart, $variant, $quantity);

    $order = app(CheckoutService::class)->placeOrder($cart, [
        'customer_email' => $customer?->email ?? "buyer-{$suffix}@example.com",
        'customer_name' => $customer?->name ?? "Buyer {$suffix}",
        'shipping_address' => ['street_line1' => 'Jl. Dahlia', 'city' => 'Jakarta'],
        'locale' => $locale,
        'session_id' => $sessionId,
    ], $customer);

    return [$order, $variant];
}

test('checkout snapshots payment_expires_at so changing SiteSetting does not retroactively expire existing orders', function (): void {
    Mail::fake();

    SiteSetting::current()->update(['payment_expiry_hours' => 24]);

    [$order] = makeOrderForPaymentExpiry(suffix: 'snap');

    expect($order->payment_expires_at)->not->toBeNull()
        ->and((int) round($order->placed_at->diffInHours($order->payment_expires_at)))->toBe(24);

    // Email includes explicit formatted deadline
    Mail::assertQueued(AwaitingPaymentMail::class, function (AwaitingPaymentMail $mail) use ($order): bool {
        return str_contains($mail->render(), (string) $order->formattedPaymentExpiresAt());
    });

    // Simulate 5 hours passing (order still has 19h left under its 24h snapshot)
    $order->update([
        'placed_at' => now()->subHours(5),
        'payment_expires_at' => now()->addHours(19),
    ]);

    // Admin shortens global payment_expiry_hours to 2 hours for a flash sale
    SiteSetting::current()->update(['payment_expiry_hours' => 2]);

    // Auto-expire MUST NOT cancel the existing order retroactively
    $this->artisan('karima:expire-unpaid-orders')->assertSuccessful();
    expect($order->refresh()->state)->toBe(OrderState::AwaitingPayment);
});

test('uploadReceipt enforces payment expiry with grace window and leaves no orphan file when rejected', function (): void {
    Mail::fake();
    Storage::fake('public');

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $bankTransfer = app(BankTransferService::class);

    // Order 1: 2 minutes past deadline (within 5-minute grace window) -> STILL ALLOWED
    [$graceOrder] = makeOrderForPaymentExpiry($customer, locale: 'id', suffix: 'grace');
    $graceOrder->update(['payment_expires_at' => now()->subMinutes(2)]);

    $submitted = $bankTransfer->uploadReceipt($graceOrder, UploadedFile::fake()->image('grace.jpg'), 'public', $customer);
    expect($submitted->state)->toBe(OrderState::PaymentSubmitted);

    // Order 2: 6 minutes past deadline (beyond grace window) -> REJECTED in Indonesian
    [$expiredIdOrder] = makeOrderForPaymentExpiry($customer, locale: 'id', suffix: 'exp-id');
    $expiredIdOrder->update(['payment_expires_at' => now()->subMinutes(Order::PAYMENT_GRACE_MINUTES + 1)]);

    $filesBefore = Storage::disk('public')->allFiles('payment-receipts');

    expect(fn () => $bankTransfer->uploadReceipt($expiredIdOrder, UploadedFile::fake()->image('late.jpg'), 'public', $customer))
        ->toThrow(DomainException::class, 'Batas waktu pembayaran telah berakhir');

    expect($expiredIdOrder->refresh()->state)->toBe(OrderState::AwaitingPayment)
        ->and($expiredIdOrder->payment_receipt_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles('payment-receipts'))->toBe($filesBefore);

    // Order 3: English locale error message
    [$expiredEnOrder] = makeOrderForPaymentExpiry($customer, locale: 'en', suffix: 'exp-en');
    $expiredEnOrder->update(['payment_expires_at' => now()->subHour()]);

    expect(fn () => $bankTransfer->uploadReceipt($expiredEnOrder, UploadedFile::fake()->image('late-en.jpg'), 'public', $customer))
        ->toThrow(DomainException::class, 'Payment deadline has passed');
});

test('rejecting a receipt after original deadline extends payment_expires_at and prevents immediate auto-expiry', function (): void {
    Mail::fake();
    Storage::fake('public');

    SiteSetting::current()->update(['payment_expiry_hours' => 24]);

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $bankTransfer = app(BankTransferService::class);
    $transitions = app(OrderTransitionService::class);

    [$order] = makeOrderForPaymentExpiry($customer, suffix: 'reject');

    // Customer uploaded receipt on time
    $order = $bankTransfer->uploadReceipt($order, UploadedFile::fake()->image('blurry.jpg'), 'public', $customer);

    // 26 hours later, original deadline has passed when admin reviews and rejects
    $order->update([
        'placed_at' => now()->subHours(26),
        'payment_expires_at' => now()->subHours(2),
        'payment_reminder_sent_at' => now()->subHours(5),
    ]);

    $rejected = $transitions->rejectPaymentReceipt($order, 'Foto buram, nominal tidak terbaca', $admin, extensionHours: 12);

    expect($rejected->state)->toBe(OrderState::AwaitingPayment)
        ->and($rejected->payment_reminder_sent_at)->toBeNull()
        ->and($rejected->payment_expires_at)->not->toBeNull()
        ->and($rejected->payment_expires_at->greaterThan(now()->addHours(11)))->toBeTrue();

    // Rejection email informs customer of the extended deadline
    Mail::assertQueued(PaymentReceiptRejectedMail::class, function (PaymentReceiptRejectedMail $mail) use ($rejected): bool {
        return str_contains($mail->render(), (string) $rejected->formattedPaymentExpiresAt());
    });

    // Running auto-expire command right after rejection MUST NOT cancel the order
    $this->artisan('karima:expire-unpaid-orders')->assertSuccessful();
    expect($rejected->refresh()->state)->toBe(OrderState::AwaitingPayment);
});

test('admin can extend payment deadline for awaiting_payment order with audit history', function (): void {
    Mail::fake();

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $transitions = app(OrderTransitionService::class);

    [$order] = makeOrderForPaymentExpiry($customer, suffix: 'extend');
    $originalDeadline = $order->payment_expires_at;
    $order->update(['payment_reminder_sent_at' => now()->subHour()]);

    $extended = $transitions->extendPaymentDeadline($order, 12, $admin, 'Konfirmasi via WhatsApp');

    expect($extended->payment_expires_at)->not->toBeNull()
        ->and($extended->payment_reminder_sent_at)->toBeNull()
        ->and((int) round($originalDeadline->diffInHours($extended->payment_expires_at)))->toBe(12);

    $history = OrderStatusHistory::query()
        ->where('order_id', $order->id)
        ->latest('id')
        ->first();

    expect($history)->not->toBeNull()
        ->and($history->actor_type)->toBe('admin')
        ->and($history->actor_id)->toBe($admin->id)
        ->and($history->note)->toContain('Konfirmasi via WhatsApp')
        ->and($history->metadata['extended_hours'] ?? null)->toBe(12);

    // Invalid hour bounds rejected
    expect(fn () => $transitions->extendPaymentDeadline($extended, 0, $admin))
        ->toThrow(DomainException::class);

    // Cannot extend after Paid
    $paid = app(BankTransferService::class)->verifyPayment($extended, $admin);
    expect(fn () => $transitions->extendPaymentDeadline($paid, 12, $admin))
        ->toThrow(DomainException::class);
});

test('expire command uses localized cancellation reasons and restores stock cleanly', function (): void {
    Mail::fake();

    [$orderEn, $variant] = makeOrderForPaymentExpiry(locale: 'en', stock: 8, quantity: 3, suffix: 'en-exp');
    $orderEn->update([
        'placed_at' => now()->subHours(25),
        'payment_expires_at' => now()->subMinutes(Order::PAYMENT_GRACE_MINUTES + 10),
    ]);

    expect($variant->refresh()->stock_on_hand)->toBe(5);

    $this->artisan('karima:expire-unpaid-orders')->assertSuccessful();

    $orderEn->refresh();
    expect($orderEn->state)->toBe(OrderState::Cancelled)
        ->and($orderEn->cancel_reason)->toBe('Automatically cancelled — payment deadline expired')
        ->and($variant->refresh()->stock_on_hand)->toBe(8)
        ->and(StockMovement::query()->where('type', StockMovementType::OrderExpired)->where('reference_id', $orderEn->id)->first()?->quantity_delta)->toBe(3);

    Mail::assertQueued(OrderCancelledMail::class, fn (OrderCancelledMail $mail): bool => $mail->hasTo($orderEn->customer_email) && str_contains($mail->render(), 'payment deadline expired'));
});

test('payment reminder command queues idempotent reminders only for eligible orders approaching expiry', function (): void {
    Mail::fake();

    // 1. Eligible order: placed 22h ago, expires in 2h
    [$eligible] = makeOrderForPaymentExpiry(suffix: 'rem-ok');
    $eligible->update([
        'placed_at' => now()->subHours(22),
        'payment_expires_at' => now()->addHours(2),
    ]);

    // 2. Too early: expires in 10h (outside 3h window)
    [$tooEarly] = makeOrderForPaymentExpiry(suffix: 'rem-early');
    $tooEarly->update([
        'placed_at' => now()->subHours(14),
        'payment_expires_at' => now()->addHours(10),
    ]);

    // 3. Too fresh: placed 10 mins ago with short 2h expiry (must not spam right after checkout)
    [$tooFresh] = makeOrderForPaymentExpiry(suffix: 'rem-fresh');
    $tooFresh->update([
        'placed_at' => now()->subMinutes(10),
        'payment_expires_at' => now()->addHours(2),
    ]);

    // 4. Already expired
    [$alreadyExpired] = makeOrderForPaymentExpiry(suffix: 'rem-exp');
    $alreadyExpired->update([
        'placed_at' => now()->subHours(26),
        'payment_expires_at' => now()->subHours(2),
    ]);

    // Dry-run sends nothing
    $this->artisan('karima:send-payment-reminders --dry-run')->assertSuccessful();
    Mail::assertNotQueued(PaymentReminderMail::class);

    // First real run sends ONLY for $eligible
    $this->artisan('karima:send-payment-reminders')->assertSuccessful();
    Mail::assertQueued(PaymentReminderMail::class, 1);
    Mail::assertQueued(PaymentReminderMail::class, function (PaymentReminderMail $mail) use ($eligible): bool {
        return $mail->hasTo($eligible->customer_email)
            && str_contains($mail->render(), (string) $eligible->formattedPaymentExpiresAt());
    });
    expect($eligible->refresh()->payment_reminder_sent_at)->not->toBeNull()
        ->and($tooEarly->refresh()->payment_reminder_sent_at)->toBeNull()
        ->and($tooFresh->refresh()->payment_reminder_sent_at)->toBeNull()
        ->and($alreadyExpired->refresh()->payment_reminder_sent_at)->toBeNull();

    // Second run is strictly idempotent (no duplicate mail)
    $this->artisan('karima:send-payment-reminders')->assertSuccessful();
    Mail::assertQueued(PaymentReminderMail::class, 1);
});

test('storefront confirmation and account history expose payment deadline props', function (): void {
    Mail::fake();

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    [$order] = makeOrderForPaymentExpiry($customer, suffix: 'ui');

    $this->actingAs($customer)
        ->get("/id/checkout/confirmation/{$order->code}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('storefront/checkout-confirmation')
            ->where('order.payment_expires_at', $order->formattedPaymentExpiresAt())
            ->where('order.payment_expires_at_iso', $order->effectivePaymentExpiresAt()?->toIso8601String())
            ->where('order.is_payment_expired', false));

    $this->actingAs($customer)
        ->get('/id/account/history')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('storefront/account')
            ->where('orders.0.payment_expires_at', $order->formattedPaymentExpiresAt())
            ->where('orders.0.is_payment_expired', false));
});

test('expire command skips orders updated concurrently after selection before lockForUpdate', function (): void {
    Mail::fake();

    $customer = User::factory()->create(['role' => UserRole::Customer]);

    [$receiptRaceOrder, $variantReceipt] = makeOrderForPaymentExpiry($customer, stock: 10, quantity: 2, suffix: 'toctou-receipt');
    $receiptRaceOrder->update([
        'placed_at' => now()->subHours(25),
        'payment_expires_at' => now()->subMinutes(Order::PAYMENT_GRACE_MINUTES + 10),
    ]);

    [$extendRaceOrder, $variantExtend] = makeOrderForPaymentExpiry($customer, stock: 10, quantity: 3, suffix: 'toctou-extend');
    $extendRaceOrder->update([
        'placed_at' => now()->subHours(25),
        'payment_expires_at' => now()->subMinutes(Order::PAYMENT_GRACE_MINUTES + 10),
    ]);

    // Simulate concurrent DB commits happening between lazyById hydration and CancelOrderAction lockForUpdate()
    Event::listen('eloquent.retrieved: '.Order::class, static function (Order $hydrated) use ($receiptRaceOrder, $extendRaceOrder): void {
        if ($hydrated->id === $receiptRaceOrder->id) {
            DB::table('orders')->where('id', $receiptRaceOrder->id)->update([
                'state' => OrderState::PaymentSubmitted->value,
                'payment_receipt_path' => 'payment-receipts/concurrent-proof.jpg',
                'payment_receipt_uploaded_at' => now(),
            ]);
        }

        if ($hydrated->id === $extendRaceOrder->id) {
            DB::table('orders')->where('id', $extendRaceOrder->id)->update([
                'payment_expires_at' => now()->addHours(12),
            ]);
        }
    });

    try {
        $this->artisan('karima:expire-unpaid-orders')->assertSuccessful();
    } finally {
        Event::forget('eloquent.retrieved: '.Order::class);
    }

    expect($receiptRaceOrder->refresh()->state)->toBe(OrderState::PaymentSubmitted)
        ->and($variantReceipt->refresh()->stock_on_hand)->toBe(8)
        ->and($extendRaceOrder->refresh()->state)->toBe(OrderState::AwaitingPayment)
        ->and($variantExtend->refresh()->stock_on_hand)->toBe(7)
        ->and(StockMovement::query()->where('type', StockMovementType::OrderExpired)->whereIn('reference_id', [$receiptRaceOrder->id, $extendRaceOrder->id])->count())->toBe(0);
});

test('payment expiry and reminder schedules use bounded overlap locks for cPanel cron', function (): void {
    $events = collect(app(Schedule::class)->events());

    $expireEvent = $events->first(static fn ($event): bool => str_contains((string) $event->command, 'karima:expire-unpaid-orders'));
    $reminderEvent = $events->first(static fn ($event): bool => str_contains((string) $event->command, 'karima:send-payment-reminders'));

    expect($expireEvent)->not->toBeNull()
        ->and($expireEvent->withoutOverlapping)->toBeTrue()
        ->and($expireEvent->expiresAt)->toBe(10)
        ->and($expireEvent->onOneServer)->toBeFalse()
        ->and($reminderEvent)->not->toBeNull()
        ->and($reminderEvent->withoutOverlapping)->toBeTrue()
        ->and($reminderEvent->expiresAt)->toBe(15)
        ->and($reminderEvent->onOneServer)->toBeFalse();
});

test('inventory restoreForOrder is idempotent at the StockMovement ledger level', function (): void {
    Mail::fake();

    [$order, $variant] = makeOrderForPaymentExpiry(stock: 10, quantity: 3, suffix: 'idemp-ledger');
    $order->update(['payment_expires_at' => now()->subHour()]);

    expect($variant->refresh()->stock_on_hand)->toBe(7);

    $this->artisan('karima:expire-unpaid-orders')->assertSuccessful();
    expect($variant->refresh()->stock_on_hand)->toBe(10);

    DB::transaction(function () use ($order, $variant): void {
        $lockedVariant = ProductVariant::query()->whereKey($variant->id)->lockForUpdate()->firstOrFail();
        $duplicate = app(InventoryService::class)->restoreForOrder(
            lockedVariant: $lockedVariant,
            quantity: 3,
            order: $order->refresh(),
            type: StockMovementType::OrderExpired,
        );

        expect($duplicate)->toBeNull();
    });

    expect($variant->refresh()->stock_on_hand)->toBe(10)
        ->and(StockMovement::query()->where('type', StockMovementType::OrderExpired)->where('reference_id', $order->id)->count())->toBe(1);
});

test('storefront confirmation and account sync grace-window expiry state and server clock offset', function (): void {
    Mail::fake();

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    [$graceOrder] = makeOrderForPaymentExpiry($customer, suffix: 'ui-grace');
    $graceOrder->update(['payment_expires_at' => now()->subMinutes(2)]);

    $this->actingAs($customer)
        ->get("/id/checkout/confirmation/{$graceOrder->code}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('order.can_upload_receipt', true)
            ->where('order.is_within_payment_grace', true)
            ->where('order.is_payment_expired', false)
            ->where('order.remaining_payment_seconds', 0)
            ->whereType('order.server_now_iso', 'string'));

    $this->actingAs($customer)
        ->get('/id/account/history')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('orders.0.is_payment_expired', false)
            ->whereType('orders.0.server_now_iso', 'string'));

    $graceOrder->update(['payment_expires_at' => now()->subMinutes(Order::PAYMENT_GRACE_MINUTES + 1)]);

    $this->actingAs($customer)
        ->get("/id/checkout/confirmation/{$graceOrder->code}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('order.can_upload_receipt', false)
            ->where('order.is_within_payment_grace', false)
            ->where('order.is_payment_expired', true));
});

test('reminder command uses SiteSetting hours, supports 30-minute flash sales, and uses temporary signed URLs', function (): void {
    Mail::fake();

    SiteSetting::current()->update(['payment_reminder_hours_before' => 4]);

    // 1. Standard order 3.5h from expiry -> eligible because SiteSetting is 4h
    [$configuredOrder] = makeOrderForPaymentExpiry(suffix: 'rem-cfg');
    $configuredOrder->update([
        'placed_at' => now()->subHours(20),
        'payment_expires_at' => now()->addMinutes(210),
    ]);

    // 2. Flash-sale 30m order at 16m elapsed -> eligible (past half of 30m window)
    [$flashEligible] = makeOrderForPaymentExpiry(suffix: 'rem-flash-ok');
    $flashEligible->update([
        'placed_at' => now()->subMinutes(16),
        'payment_expires_at' => now()->addMinutes(14),
    ]);

    // 3. Flash-sale 30m order at 2m elapsed -> skipped (must not spam right after checkout)
    [$flashTooFresh] = makeOrderForPaymentExpiry(suffix: 'rem-flash-fresh');
    $flashTooFresh->update([
        'placed_at' => now()->subMinutes(2),
        'payment_expires_at' => now()->addMinutes(28),
    ]);

    $this->artisan('karima:send-payment-reminders')->assertSuccessful();

    Mail::assertQueued(PaymentReminderMail::class, 2);
    Mail::assertQueued(PaymentReminderMail::class, function (PaymentReminderMail $mail) use ($configuredOrder): bool {
        if (! $mail->hasTo($configuredOrder->customer_email)) {
            return false;
        }

        $confirmUrl = (string) ($mail->content()->with['confirmUrl'] ?? '');

        return str_contains($confirmUrl, 'expires=') && str_contains($confirmUrl, 'signature=');
    });

    expect($configuredOrder->refresh()->payment_reminder_sent_at)->not->toBeNull()
        ->and($flashEligible->refresh()->payment_reminder_sent_at)->not->toBeNull()
        ->and($flashTooFresh->refresh()->payment_reminder_sent_at)->toBeNull();
});

test('order payment deadline formatting respects locale and AwaitingPaymentMail uses order snapshot hours', function (): void {
    Mail::fake();
    SiteSetting::current()->update(['payment_expiry_hours' => 24]);

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    [$orderEn] = makeOrderForPaymentExpiry($customer, locale: 'en', suffix: 'fmt-en');
    $orderEn->update([
        'placed_at' => CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta'),
        'payment_expires_at' => CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Jakarta'),
    ]);

    expect($orderEn->formattedPaymentExpiresAt('en'))->toBe('10 Dec 2026, 10:00 WIB (UTC+7)')
        ->and($orderEn->formattedPaymentExpiresAt('id'))->toBe('10 Des 2026, 10:00 WIB');

    SiteSetting::current()->update(['payment_expiry_hours' => 6]);
    $mail = new AwaitingPaymentMail($orderEn->fresh());

    expect($mail->content()->with['paymentExpiryHours'])->toBe(24)
        ->and($mail->content()->with['paymentExpiresAt'])->toBe('10 Dec 2026, 10:00 WIB (UTC+7)');
});
