<?php

use App\Enums\OrderState;
use App\Enums\PromotionType;
use App\Enums\UserRole;
use App\Events\OrderCancelled;
use App\Events\OrderPaid;
use App\Events\OrderPlaced;
use App\Events\PaymentReceiptUploaded;
use App\Models\Facet;
use App\Models\FacetValue;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\User;
use App\Services\BankTransferService;
use App\Services\CancelOrderAction;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderCodeService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

test('order code matches karima jakarta format', function (): void {
    $service = app(OrderCodeService::class);
    $fixedUtc = CarbonImmutable::parse('2026-11-26 08:30:00', 'UTC'); // 15:30 WIB

    $code = $service->generate($fixedUtc);

    expect($code)->toMatch('/^KRM-[A-Z0-9]{8}2611261530$/');
});

test('guest checkout creates unactivated customer, applies specific-product discount, decrements stock, and dispatches event', function (): void {
    Event::fake([OrderPlaced::class]);

    $facet = Facet::query()->create(['code' => 'promo-tag', 'name' => ['id' => 'Promo', 'en' => 'Promo']]);
    $facetValue = FacetValue::query()->create(['facet_id' => $facet->id, 'code' => 'ramadan', 'name' => ['id' => 'Ramadan', 'en' => 'Ramadan']]);

    $productA = Product::query()->create([
        'slug' => 'gamis-karima-a',
        'name' => ['id' => 'Gamis Karima A', 'en' => 'Karima Dress A'],
        'weight' => 450,
    ]);
    $productA->facetValues()->attach($facetValue->id);

    $variantA = ProductVariant::query()->create([
        'product_id' => $productA->id,
        'sku' => 'KRM-GAMIS-A-M',
        'name' => ['id' => 'Gamis A - M', 'en' => 'Dress A - M'],
        'price' => 350000,
        'stock_on_hand' => 10,
        'track_inventory' => true,
        'weight' => 500,
    ]);

    $productB = Product::query()->create([
        'slug' => 'khimar-karima-b',
        'name' => ['id' => 'Khimar Karima B', 'en' => 'Karima Khimar B'],
        'weight' => 250,
    ]);

    $variantB = ProductVariant::query()->create([
        'product_id' => $productB->id,
        'sku' => 'KRM-KHIMAR-B',
        'name' => ['id' => 'Khimar B', 'en' => 'Khimar B'],
        'price' => 150000,
        'stock_on_hand' => 5,
        'track_inventory' => true,
    ]);

    Promotion::query()->create([
        'code' => 'RAMADAN25K',
        'name' => 'Potongan 25rb per item Ramadan',
        'type' => PromotionType::SpecificProductsFixedItem,
        'discount_value' => 25000,
        'target_facet_value_ids' => [$facetValue->id],
        'is_active' => true,
    ]);

    $cartService = app(CartService::class);
    $cart = $cartService->resolve(null, 'guest-session-123');
    $cartService->addItem($cart, $variantA, 2); // 700.000 - (2 * 25.000) = 650.000
    $cartService->addItem($cart, $variantB, 1); // 150.000 (no discount)
    $cartService->applyCoupon($cart, 'ramadan25k');
    $cartService->setShipping($cart, '6186', 'jne', 'REG', 18000, '1-2 hari');

    $order = app(CheckoutService::class)->placeOrder($cart, [
        'customer_email' => 'aisyah@example.com',
        'customer_name' => 'Aisyah',
        'customer_phone' => '08123456789',
        'shipping_address' => [
            'street_line1' => 'Jl. Kemang Raya No. 10',
            'city' => 'Jakarta Selatan',
            'postal_code' => '12730',
        ],
        'locale' => 'id',
        'session_id' => 'guest-session-123',
    ]);

    expect($order->state)->toBe(OrderState::AwaitingPayment)
        ->and($order->subtotal)->toBe(850000)
        ->and($order->discount_total)->toBe(50000)
        ->and($order->shipping_total)->toBe(18000)
        ->and($order->grand_total)->toBe(818000)
        ->and($order->items)->toHaveCount(2)
        ->and($variantA->refresh()->stock_on_hand)->toBe(8)
        ->and($variantB->refresh()->stock_on_hand)->toBe(4);

    $guestUser = User::query()->where('email', 'aisyah@example.com')->first();
    expect($guestUser)->not->toBeNull()
        ->and($guestUser?->has_password)->toBeFalse()
        ->and($guestUser?->role)->toBe(UserRole::Customer);

    Event::assertDispatched(OrderPlaced::class, fn (OrderPlaced $e): bool => $e->order->id === $order->id && $e->activationToken !== null);
});

test('bank transfer upload receipt, admin verify, and customer cancellation rules work as expected', function (): void {
    Storage::fake('public');
    Event::fake([PaymentReceiptUploaded::class, OrderPaid::class, OrderCancelled::class]);

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $otherUser = User::factory()->create(['role' => UserRole::Customer]);

    $product = Product::query()->create(['slug' => 'abaya-1', 'name' => ['id' => 'Abaya 1']]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'ABY-001',
        'name' => ['id' => 'Abaya 1 - L'],
        'price' => 400000,
        'stock_on_hand' => 5,
        'track_inventory' => true,
    ]);

    $cartService = app(CartService::class);
    $cart = $cartService->resolve($customer, null);
    $cartService->addItem($cart, $variant, 2);

    $order = app(CheckoutService::class)->placeOrder($cart, [
        'customer_email' => $customer->email,
        'customer_name' => $customer->name,
        'shipping_address' => ['street_line1' => 'Jl. Sudirman', 'city' => 'Jakarta'],
    ], $customer);

    expect($variant->refresh()->stock_on_hand)->toBe(3);

    // Other user cannot cancel
    expect(fn () => app(CancelOrderAction::class)->execute($order, $otherUser))
        ->toThrow(DomainException::class, 'Not authorized');

    // Upload payment receipt -> transitions to PaymentSubmitted
    $file = UploadedFile::fake()->image('bukti-transfer.jpg', 800, 600);
    $bankTransfer = app(BankTransferService::class);
    $updated = $bankTransfer->uploadReceipt($order, $file, 'public');

    expect($updated->state)->toBe(OrderState::PaymentSubmitted)
        ->and($updated->payment_receipt_path)->not->toBeNull();
    Storage::disk('public')->assertExists((string) $updated->payment_receipt_path);
    Event::assertDispatched(PaymentReceiptUploaded::class);

    // Customer CANNOT cancel once payment receipt is uploaded
    expect(fn () => app(CancelOrderAction::class)->execute($updated, $customer))
        ->toThrow(DomainException::class, 'Order cannot be cancelled in state');

    // Admin verifies payment -> Paid
    $paid = $bankTransfer->verifyPayment($updated);
    expect($paid->state)->toBe(OrderState::Paid)
        ->and($paid->paid_at)->not->toBeNull();
    Event::assertDispatched(OrderPaid::class);

    // Separate awaiting_payment order CAN be cancelled by owner and restores stock
    $cart2 = $cartService->resolve($customer, null);
    $cartService->addItem($cart2, $variant, 1);
    $order2 = app(CheckoutService::class)->placeOrder($cart2, [
        'customer_email' => $customer->email,
        'customer_name' => $customer->name,
        'shipping_address' => ['street_line1' => 'Jl. Sudirman', 'city' => 'Jakarta'],
    ], $customer);

    expect($variant->refresh()->stock_on_hand)->toBe(2);

    $cancelled = app(CancelOrderAction::class)->execute($order2, $customer);
    expect($cancelled->state)->toBe(OrderState::Cancelled)
        ->and($variant->refresh()->stock_on_hand)->toBe(3);
    Event::assertDispatched(OrderCancelled::class);
});

test('scheduled commands cleanup old payment receipts and sync expired promotions', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('payment-receipts/old-paid.jpg', 'old');
    Storage::disk('public')->put('payment-receipts/recent-paid.jpg', 'recent');

    $oldOrder = Order::query()->create([
        'code' => 'KRM-OLDORDER2610010000',
        'customer_email' => 'old@example.com',
        'customer_name' => 'Old Customer',
        'state' => OrderState::Paid,
        'shipping_address' => ['city' => 'Jakarta'],
        'payment_receipt_path' => 'payment-receipts/old-paid.jpg',
        'payment_receipt_disk' => 'public',
    ]);
    $oldOrder->timestamps = false;
    $oldOrder->forceFill(['updated_at' => now()->subDays(35)])->save();

    $recentOrder = Order::query()->create([
        'code' => 'KRM-NEWORDER2611250000',
        'customer_email' => 'recent@example.com',
        'customer_name' => 'Recent Customer',
        'state' => OrderState::Paid,
        'shipping_address' => ['city' => 'Jakarta'],
        'payment_receipt_path' => 'payment-receipts/recent-paid.jpg',
        'payment_receipt_disk' => 'public',
    ]);

    $expiredPromo = Promotion::query()->create([
        'code' => 'EXPIRED10',
        'name' => 'Expired Promo',
        'type' => PromotionType::PercentageOrder,
        'discount_value' => 10,
        'ends_at' => now()->subDay(),
        'is_active' => true,
        'is_cleaned_up' => false,
    ]);

    $this->artisan('karima:cleanup-payment-receipts --days=30')->assertSuccessful();
    $this->artisan('karima:sync-promotions')->assertSuccessful();

    Storage::disk('public')->assertMissing('payment-receipts/old-paid.jpg');
    Storage::disk('public')->assertExists('payment-receipts/recent-paid.jpg');

    expect($oldOrder->refresh()->payment_receipt_path)->toBeNull()
        ->and($recentOrder->refresh()->payment_receipt_path)->toBe('payment-receipts/recent-paid.jpg')
        ->and($expiredPromo->refresh()->is_active)->toBeFalse()
        ->and($expiredPromo->is_cleaned_up)->toBeTrue();
});
