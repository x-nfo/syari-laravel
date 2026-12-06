<?php

use App\Enums\OrderState;
use App\Events\PaymentReceiptUploaded;
use App\Models\Order;
use App\Models\User;
use App\Services\BankTransferService;
use App\Services\OrderTransitionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function makePayableOrder(string $locale = 'id'): Order
{
    return Order::query()->create([
        'code' => 'KRM-'.strtoupper(Str::random(8)),
        'customer_email' => 'buyer@example.com',
        'customer_name' => 'Buyer',
        'state' => OrderState::AwaitingPayment,
        'shipping_address' => ['city' => 'Jakarta'],
        'payment_expires_at' => now()->addHours(24),
        'locale' => $locale,
    ]);
}

function fakeReceipt(): UploadedFile
{
    return UploadedFile::fake()->image('bukti-transfer.jpg', 800, 600);
}

function rejectReceiptAsAdmin(Order $order): Order
{
    $admin = User::factory()->create();

    return app(OrderTransitionService::class)->rejectPaymentReceipt(
        order: $order,
        reason: 'Nominal transfer tidak sesuai',
        actor: $admin,
    );
}

test('second upload while state is payment_submitted is rejected', function (): void {
    Storage::fake('public');
    Event::fake([PaymentReceiptUploaded::class]);

    $order = makePayableOrder('id');
    $service = app(BankTransferService::class);

    $submitted = $service->uploadReceipt($order, fakeReceipt(), 'public');
    expect($submitted->state)->toBe(OrderState::PaymentSubmitted);

    expect(fn () => $service->uploadReceipt($submitted, fakeReceipt(), 'public'))
        ->toThrow(DomainException::class, 'Payment receipt cannot be uploaded when order state is payment_submitted.');

    Event::assertDispatchedTimes(PaymentReceiptUploaded::class, 1);
});

test('after admin rejection customer can upload again and is capped at three uploads', function (): void {
    Storage::fake('public');
    Event::fake([PaymentReceiptUploaded::class]);

    $order = makePayableOrder('id');
    $service = app(BankTransferService::class);

    $first = $service->uploadReceipt($order, fakeReceipt(), 'public');
    $rejected = rejectReceiptAsAdmin($first);

    expect($rejected->state)->toBe(OrderState::AwaitingPayment)
        ->and($rejected->payment_rejection_reason)->toBe('Nominal transfer tidak sesuai')
        ->and($rejected->payment_receipt_path)->toBeNull();

    $second = $service->uploadReceipt($rejected, fakeReceipt(), 'public');
    expect($second->state)->toBe(OrderState::PaymentSubmitted)
        ->and($second->payment_rejection_reason)->toBeNull();

    $rejectedAgain = rejectReceiptAsAdmin($second);
    expect($rejectedAgain->state)->toBe(OrderState::AwaitingPayment);

    $third = $service->uploadReceipt($rejectedAgain, fakeReceipt(), 'public');
    expect($third->state)->toBe(OrderState::PaymentSubmitted);

    $rejectedThird = rejectReceiptAsAdmin($third);
    expect($rejectedThird->state)->toBe(OrderState::AwaitingPayment);

    expect($rejectedThird->statusHistories()
        ->where('to_state', OrderState::PaymentSubmitted->value)
        ->where('actor_type', 'customer')
        ->count())->toBe(3);

    expect(fn () => $service->uploadReceipt($rejectedThird, fakeReceipt(), 'public'))
        ->toThrow(
            DomainException::class,
            'Batas maksimal unggah bukti transfer (3 kali) untuk pesanan ini telah tercapai. Hubungi admin jika membutuhkan bantuan.',
        );

    Event::assertDispatchedTimes(PaymentReceiptUploaded::class, 3);
});

test('upload limit message is bilingual for english orders', function (): void {
    Storage::fake('public');
    Event::fake([PaymentReceiptUploaded::class]);

    $order = makePayableOrder('en');
    $service = app(BankTransferService::class);

    $current = $order;

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $submitted = $service->uploadReceipt($current, fakeReceipt(), 'public');
        $current = rejectReceiptAsAdmin($submitted);
    }

    expect(fn () => $service->uploadReceipt($current, fakeReceipt(), 'public'))
        ->toThrow(
            DomainException::class,
            'Maximum payment proof upload limit (3 attempts) for this order has been reached. Please contact support for assistance.',
        );
});
