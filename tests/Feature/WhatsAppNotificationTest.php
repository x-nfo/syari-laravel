<?php

use App\Enums\OrderState;
use App\Events\PaymentReceiptUploaded;
use App\Models\Order;
use App\Models\SiteSetting;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function createWhatsAppTestOrder(array $overrides = []): Order
{
    return Order::query()->create(array_merge([
        'code' => 'KRM-WA000001',
        'customer_email' => 'aisyah@example.com',
        'customer_name' => 'Aisyah',
        'customer_phone' => '081298765432',
        'state' => OrderState::AwaitingPayment,
        'shipping_address' => ['street_line1' => 'Jl. Kemang Raya No. 10', 'city' => 'Jakarta Selatan'],
        'subtotal' => 750000,
        'grand_total' => 750000,
    ], $overrides));
}

beforeEach(function (): void {
    config()->set('services.whatsapp.enabled', true);
    config()->set('services.whatsapp.endpoint', 'https://api.fonnte.com/send');
    config()->set('services.whatsapp.token', 'test-whatsapp-token');
    config()->set('services.whatsapp.admin_phone', null);
});

test('sends a WhatsApp notification to the admin when a receipt is uploaded', function (): void {
    Http::fake([
        'https://api.fonnte.com/send' => Http::response(['status' => true], 200),
    ]);

    $settings = SiteSetting::current();
    $settings->update([
        'admin_whatsapp' => '0812-3456-7890',
        'whatsapp_notifications_enabled' => true,
    ]);

    $order = createWhatsAppTestOrder();

    PaymentReceiptUploaded::dispatch($order);

    Http::assertSent(function (Request $request): bool {
        $message = (string) $request['message'];

        return $request->url() === 'https://api.fonnte.com/send'
            && $request->hasHeader('Authorization', 'test-whatsapp-token')
            && $request['target'] === '6281234567890'
            && str_contains($message, 'KRM-WA000001')
            && str_contains($message, 'Aisyah')
            && str_contains($message, '081298765432')
            && str_contains($message, 'Rp 750.000')
            && str_contains($message, '/admin');
    });
});

test('does not send a WhatsApp notification when the feature is disabled', function (): void {
    Http::fake();

    $settings = SiteSetting::current();
    $settings->update([
        'admin_whatsapp' => '081234567890',
        'whatsapp_notifications_enabled' => false,
    ]);

    PaymentReceiptUploaded::dispatch(createWhatsAppTestOrder());

    Http::assertNothingSent();
});

test('does not send a WhatsApp notification when the admin phone is empty', function (): void {
    Http::fake();
    config()->set('services.whatsapp.admin_phone', '');

    $settings = SiteSetting::current();
    $settings->update([
        'admin_whatsapp' => null,
        'whatsapp_notifications_enabled' => true,
    ]);

    PaymentReceiptUploaded::dispatch(createWhatsAppTestOrder());

    Http::assertNothingSent();
});

test('site setting normalizes admin whatsapp and the event triggers the listener', function (): void {
    Http::fake([
        'https://api.fonnte.com/send' => Http::response(['status' => true], 200),
    ]);

    $settings = SiteSetting::current();
    $settings->update([
        'admin_whatsapp' => '0812 3456 7890',
        'whatsapp_notifications_enabled' => true,
    ]);

    expect(SiteSetting::current()->admin_whatsapp)->toBe('6281234567890');

    PaymentReceiptUploaded::dispatch(createWhatsAppTestOrder());

    Http::assertSent(fn (Request $request): bool => $request['target'] === '6281234567890');
});
