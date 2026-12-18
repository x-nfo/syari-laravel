<?php

use App\Enums\OrderState;
use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Filament\Resources\Orders\Actions\VerifyPaymentAction;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\BankTransferService;
use App\Services\RbacService;
use App\Support\MediaHelper;
use Database\Seeders\RbacSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function makeSubmittedOrder(): Order
{
    return Order::query()->create([
        'code' => 'KRM-LIVE-'.strtoupper(bin2hex(random_bytes(3))),
        'customer_email' => 'buyer@example.com',
        'customer_name' => 'Aisyah',
        'customer_phone' => '08123456789',
        'state' => OrderState::PaymentSubmitted,
        'shipping_address' => ['street_line1' => 'Jl. Kemang', 'city' => 'Jakarta'],
        'shipping_courier' => 'jne',
        'shipping_service' => 'REG',
        'subtotal' => 250000,
        'discount_total' => 0,
        'shipping_total' => 20000,
        'grand_total' => 270000,
        'payment_method' => 'bank_transfer',
        'payment_receipt_path' => 'payment-receipts/proof.jpg',
        'payment_receipt_uploaded_at' => now(),
        'placed_at' => now(),
        'locale' => 'id',
    ]);
}

function makeSuperAdmin(): User
{
    test()->seed(RbacSeeder::class);

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($admin, [SystemRole::SuperAdmin->value]);

    return $admin;
}

test('EditOrder header actions refresh reactively across chained transitions without full page reload', function (): void {
    Mail::fake();

    $admin = makeSuperAdmin();
    $order = makeSubmittedOrder();

    $this->actingAs($admin);
    expect(OrderResource::getNavigationBadge())->toBe('1');

    $component = Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
        ->assertActionVisible('verifyPayment')
        ->assertActionHidden('startProcessing')
        ->assertActionHidden('markShipped')
        ->assertActionHidden('markDelivered')
        ->assertSee(OrderState::PaymentSubmitted->label('id'));

    // 1. Verifikasi Lunas -> Proses langsung muncul tanpa reload
    $component
        ->callAction('verifyPayment')
        ->assertHasNoActionErrors()
        ->assertActionHidden('verifyPayment')
        ->assertActionHidden('rejectReceipt')
        ->assertActionVisible('startProcessing')
        ->assertActionHidden('markShipped')
        ->assertActionHidden('markDelivered')
        ->assertSee(OrderState::Paid->label('id'));

    expect(OrderResource::getNavigationBadge())->toBeNull();

    // 2. Mulai Proses / Kemas -> Kirim & Input Resi langsung muncul
    $component
        ->callAction('startProcessing')
        ->assertHasNoActionErrors()
        ->assertActionHidden('startProcessing')
        ->assertActionVisible('markShipped')
        ->assertActionHidden('markDelivered')
        ->assertSee(OrderState::Processing->label('id'));

    // 3. Kirim & Input Resi -> Tandai Selesai langsung muncul
    $component
        ->callAction('markShipped', data: [
            'shipping_tracking_number' => 'JNE-123456789',
            'shipping_courier' => 'jne',
            'shipping_service' => 'REG',
        ])
        ->assertHasNoActionErrors()
        ->assertActionHidden('markShipped')
        ->assertActionVisible('markDelivered')
        ->assertActionHidden('cancelOrder')
        ->assertSee(OrderState::Shipped->label('id'));

    // 4. Tandai Selesai -> seluruh aksi transisi selesai tersembunyi
    $component
        ->callAction('markDelivered')
        ->assertHasNoActionErrors()
        ->assertActionHidden('markDelivered')
        ->assertSee(OrderState::Delivered->label('id'));

    expect($order->refresh()->state)->toBe(OrderState::Delivered);

    $histories = OrderStatusHistory::query()
        ->where('order_id', $order->id)
        ->orderBy('id')
        ->pluck('to_state')
        ->map(static fn (OrderState $state): string => $state->value)
        ->all();

    expect($histories)->toBe([
        OrderState::Paid->value,
        OrderState::Processing->value,
        OrderState::Shipped->value,
        OrderState::Delivered->value,
    ]);
});

test('ListOrders table actions refresh reactively across chained transitions without full page reload', function (): void {
    Mail::fake();

    $admin = makeSuperAdmin();
    $order = makeSubmittedOrder();

    $this->actingAs($admin);
    expect(OrderResource::getNavigationBadge())->toBe('1');

    $component = Livewire::test(ListOrders::class)
        ->assertTableActionVisible('verifyPayment', $order)
        ->assertTableActionHidden('startProcessing', $order)
        ->assertTableActionHidden('markShipped', $order)
        ->assertTableActionHidden('markDelivered', $order)
        ->assertSee(OrderState::PaymentSubmitted->label());

    // 1. Verifikasi Lunas -> Proses langsung muncul di baris tabel
    $component
        ->callTableAction('verifyPayment', $order)
        ->assertHasNoTableActionErrors()
        ->assertTableActionHidden('verifyPayment', $order)
        ->assertTableActionVisible('startProcessing', $order)
        ->assertTableActionHidden('markShipped', $order)
        ->assertTableActionHidden('markDelivered', $order)
        ->assertSee(OrderState::Paid->label());

    expect(OrderResource::getNavigationBadge())->toBeNull();

    // 2. Proses -> Kirim langsung muncul di baris tabel
    $component
        ->callTableAction('startProcessing', $order)
        ->assertHasNoTableActionErrors()
        ->assertTableActionHidden('startProcessing', $order)
        ->assertTableActionVisible('markShipped', $order)
        ->assertTableActionHidden('markDelivered', $order)
        ->assertSee(OrderState::Processing->label());

    // 3. Kirim -> Selesai langsung muncul di baris tabel
    $component
        ->callTableAction('markShipped', $order, data: [
            'shipping_tracking_number' => 'JNE-987654321',
        ])
        ->assertHasNoTableActionErrors()
        ->assertTableActionHidden('markShipped', $order)
        ->assertTableActionVisible('markDelivered', $order)
        ->assertTableActionHidden('cancelOrder', $order)
        ->assertSee(OrderState::Shipped->label());

    // 4. Selesai -> seluruh aksi transisi selesai tersembunyi
    $component
        ->callTableAction('markDelivered', $order)
        ->assertHasNoTableActionErrors()
        ->assertTableActionHidden('markDelivered', $order)
        ->assertSee(OrderState::Delivered->label());

    expect($order->refresh()->state)->toBe(OrderState::Delivered);

    $histories = OrderStatusHistory::query()
        ->where('order_id', $order->id)
        ->orderBy('id')
        ->pluck('to_state')
        ->map(static fn (OrderState $state): string => $state->value)
        ->all();

    expect($histories)->toBe([
        OrderState::Paid->value,
        OrderState::Processing->value,
        OrderState::Shipped->value,
        OrderState::Delivered->value,
    ]);
});

function makeAwaitingPaymentOrderWithoutReceipt(?string $receiptPath = null): Order
{
    return Order::query()->create([
        'code' => 'KRM-NOPROOF-'.strtoupper(bin2hex(random_bytes(3))),
        'customer_email' => 'buyer@example.com',
        'customer_name' => 'Khadijah',
        'customer_phone' => '08123456780',
        'state' => OrderState::AwaitingPayment,
        'shipping_address' => ['street_line1' => 'Jl. Sudirman', 'city' => 'Jakarta'],
        'shipping_courier' => 'jne',
        'shipping_service' => 'REG',
        'subtotal' => 300000,
        'discount_total' => 0,
        'shipping_total' => 25000,
        'grand_total' => 325000,
        'payment_method' => 'bank_transfer',
        'payment_receipt_path' => $receiptPath,
        'payment_expires_at' => now()->addHours(12),
        'placed_at' => now(),
        'locale' => 'id',
    ]);
}

test('verifyPayment on order with existing receipt records customer receipt source and verifies immediately', function (): void {
    Mail::fake();

    $admin = makeSuperAdmin();
    $order = makeSubmittedOrder();

    $this->actingAs($admin);

    $schemaHtml = collect(VerifyPaymentAction::formSchema($order))
        ->map(static fn ($component): string => (string) $component->getContent()?->toHtml())
        ->implode("\n");

    expect($schemaHtml)
        ->toContain('Rp 270.000')
        ->toContain('Buka Bukti Transfer di Tab Baru');

    Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('verifyPayment')
        ->assertHasNoActionErrors()
        ->assertActionHidden('verifyPayment')
        ->assertActionVisible('startProcessing');

    $history = OrderStatusHistory::query()
        ->where('order_id', $order->id)
        ->where('to_state', OrderState::Paid->value)
        ->latest('id')
        ->first();

    expect($history)->not->toBeNull()
        ->and($history->actor_id)->toBe($admin->id)
        ->and($history->actor_type)->toBe('admin')
        ->and($history->created_at)->not->toBeNull()
        ->and($history->note)->toContain('Bukti transfer dari pembeli')
        ->and($history->metadata['receipt_source'] ?? null)->toBe('customer');
});

test('verifyPayment rejects order without payment receipt when admin does not upload one in modal', function (string $emptyValue): void {
    Mail::fake();

    $admin = makeSuperAdmin();
    $order = makeAwaitingPaymentOrderWithoutReceipt($emptyValue === 'empty' ? '   ' : null);

    $this->actingAs($admin);

    // EditOrder modal validation rejects empty upload
    Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('verifyPayment')
        ->assertHasActionErrors(['payment_receipt' => 'required']);

    // ListOrders table action modal validation rejects empty upload
    Livewire::test(ListOrders::class)
        ->callTableAction('verifyPayment', $order)
        ->assertHasTableActionErrors(['payment_receipt' => 'required']);

    // Server-side service guard also rejects when requireReceipt is enforced
    expect(fn () => app(BankTransferService::class)->verifyPayment(
        order: $order->refresh(),
        actor: $admin,
        requireReceipt: true,
    ))->toThrow(DomainException::class, 'Bukti transfer wajib diunggah sebelum memverifikasi lunas pesanan.');

    expect($order->refresh()->state)->toBe(OrderState::AwaitingPayment)
        ->and($order->paid_at)->toBeNull();
})->with(['null', 'empty']);

test('verifyPayment on EditOrder allows admin to upload receipt in modal, stores file, records audit trail, and reveals startProcessing', function (): void {
    Mail::fake();
    Storage::fake(MediaHelper::receiptDisk());

    $admin = makeSuperAdmin();
    $order = makeAwaitingPaymentOrderWithoutReceipt();

    $this->actingAs($admin);

    $receipt = UploadedFile::fake()->image('wa-transfer-proof.png', 600, 800);

    Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('verifyPayment', data: [
            'payment_receipt' => $receipt,
        ])
        ->assertHasNoActionErrors()
        ->assertActionHidden('verifyPayment')
        ->assertActionVisible('startProcessing')
        ->assertSee(OrderState::Paid->label('id'));

    $order->refresh();

    expect($order->state)->toBe(OrderState::Paid)
        ->and($order->paid_at)->not->toBeNull()
        ->and($order->payment_receipt_path)->not->toBeNull()
        ->and($order->payment_receipt_disk)->toBe(MediaHelper::receiptDisk())
        ->and($order->payment_receipt_uploaded_at)->not->toBeNull();

    Storage::disk(MediaHelper::receiptDisk())->assertExists((string) $order->payment_receipt_path);

    $history = OrderStatusHistory::query()
        ->where('order_id', $order->id)
        ->where('to_state', OrderState::Paid->value)
        ->latest('id')
        ->first();

    expect($history)->not->toBeNull()
        ->and($history->actor_id)->toBe($admin->id)
        ->and($history->actor_type)->toBe('admin')
        ->and($history->created_at)->not->toBeNull()
        ->and($history->note)->toContain('Diunggah oleh admin')
        ->and($history->metadata['receipt_source'] ?? null)->toBe('admin');
});

test('verifyPayment on ListOrders allows admin to upload receipt in modal, stores file, and reveals startProcessing', function (): void {
    Mail::fake();
    Storage::fake(MediaHelper::receiptDisk());

    $admin = makeSuperAdmin();
    $order = makeAwaitingPaymentOrderWithoutReceipt();

    $this->actingAs($admin);

    $receipt = UploadedFile::fake()->image('wa-transfer-table.jpg', 600, 800);

    Livewire::test(ListOrders::class)
        ->callTableAction('verifyPayment', $order, data: [
            'payment_receipt' => $receipt,
        ])
        ->assertHasNoTableActionErrors()
        ->assertTableActionHidden('verifyPayment', $order)
        ->assertTableActionVisible('startProcessing', $order)
        ->assertSee(OrderState::Paid->label());

    $order->refresh();

    expect($order->state)->toBe(OrderState::Paid)
        ->and($order->payment_receipt_path)->not->toBeNull();

    Storage::disk(MediaHelper::receiptDisk())->assertExists((string) $order->payment_receipt_path);
});
