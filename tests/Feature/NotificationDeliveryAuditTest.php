<?php

use App\Enums\OrderState;
use App\Events\PaymentReceiptUploaded;
use App\Listeners\SendAdminPaymentReceiptEmail;
use App\Listeners\SendAdminPaymentReceiptWhatsApp;
use App\Listeners\SendOrderCancelledEmail;
use App\Listeners\SendOrderDeliveredEmail;
use App\Listeners\SendOrderPlacedEmail;
use App\Listeners\SendOrderShippedEmail;
use App\Listeners\SendPaymentReceiptRejectedEmail;
use App\Listeners\SendPaymentReceivedEmail;
use App\Models\Order;
use App\Models\SiteSetting;
use App\Services\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

function createAuditNotificationOrder(array $overrides = []): Order
{
    return Order::query()->create(array_merge([
        'code' => 'KRM-NOTIF'.strtoupper(uniqid()),
        'customer_email' => 'notif@example.com',
        'customer_name' => 'Notif Buyer',
        'customer_phone' => '081200000001',
        'state' => OrderState::AwaitingPayment,
        'shipping_address' => ['street_line1' => 'Jl. Audit No. 1', 'city' => 'Jakarta'],
        'subtotal' => 250000,
        'grand_total' => 250000,
        'placed_at' => now()->subHours(22),
        'payment_expires_at' => now()->addHours(2),
    ], $overrides));
}

test('every transactional notification listener is queued and deferred until after commit', function (): void {
    $listeners = [
        SendOrderPlacedEmail::class,
        SendPaymentReceivedEmail::class,
        SendOrderShippedEmail::class,
        SendOrderDeliveredEmail::class,
        SendOrderCancelledEmail::class,
        SendPaymentReceiptRejectedEmail::class,
        SendAdminPaymentReceiptEmail::class,
        SendAdminPaymentReceiptWhatsApp::class,
    ];

    foreach ($listeners as $listener) {
        expect($listener)->toImplement(ShouldQueueAfterCommit::class)
            ->and($listener)->toImplement(ShouldQueue::class);
    }
});

test('payment reminder releases its claim when queueing the mail fails, so the next run can retry', function (): void {
    $order = createAuditNotificationOrder();

    // Force the mail queue push to fail by pointing the database queue at a missing table.
    config()->set('queue.default', 'database');
    config()->set('queue.connections.database.table', 'missing_jobs_table');

    $this->artisan('karima:send-payment-reminders')->assertSuccessful();

    expect($order->refresh()->payment_reminder_sent_at)->toBeNull();

    // Restore a working queue connection: a fresh run must claim and queue the reminder.
    config()->set('queue.connections.fresh_jobs', [
        'driver' => 'database',
        'connection' => env('DB_QUEUE_CONNECTION'),
        'table' => 'jobs',
        'queue' => 'default',
        'retry_after' => 90,
        'after_commit' => false,
    ]);
    config()->set('queue.default', 'fresh_jobs');

    $this->artisan('karima:send-payment-reminders')->assertSuccessful();

    expect($order->refresh()->payment_reminder_sent_at)->not->toBeNull();
});

test('whatsapp service returns false and does not throw when the gateway is not configured', function (): void {
    config()->set('services.whatsapp.token', '');
    config()->set('services.whatsapp.endpoint', '');

    expect(app(WhatsAppService::class)->send('081234567890', 'hello'))->toBeFalse();
});

test('whatsapp service throws on a configured gateway failure so the queued listener retries', function (): void {
    config()->set('services.whatsapp.token', 'test-token');
    config()->set('services.whatsapp.endpoint', 'https://api.fonnte.com/send');

    Http::fake([
        'https://api.fonnte.com/send' => Http::response(['status' => false], 500),
    ]);

    expect(fn () => app(WhatsAppService::class)->send('081234567890', 'hello'))
        ->toThrow(RuntimeException::class);
});

test('admin receipt email is skipped safely when no admin address is configured', function (): void {
    Mail::fake();
    Http::fake();

    config()->set('services.karima.admin_email', '');

    $settings = SiteSetting::current();
    $settings->update(['admin_email' => '', 'whatsapp_notifications_enabled' => false]);

    PaymentReceiptUploaded::dispatch(createAuditNotificationOrder());

    Mail::assertNothingQueued();
});
