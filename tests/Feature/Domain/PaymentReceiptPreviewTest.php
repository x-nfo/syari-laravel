<?php

use App\Enums\OrderState;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

function makeReceiptOrder(array $overrides = []): Order
{
    return Order::query()->create(array_merge([
        'code' => 'KRM-RCPT'.strtoupper(substr(md5((string) random_int(1, 99999)), 0, 6)),
        'customer_email' => 'buyer@example.com',
        'customer_name' => 'Buyer',
        'state' => OrderState::PaymentSubmitted,
        'shipping_address' => ['city' => 'Jakarta'],
        'payment_receipt_path' => 'payment-receipts/proof.jpg',
        'payment_receipt_disk' => 'local',
        'payment_receipt_uploaded_at' => now(),
        'locale' => 'id',
    ], $overrides));
}

test('receipt download returns inline disposition for the valid signed owner link', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    Storage::disk('local')->put('payment-receipts/proof.jpg', 'fake-image-bytes');

    $order = makeReceiptOrder();

    $response = $this->get($order->paymentReceiptUrl());

    $response->assertOk();
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Content-Disposition'))->toStartWith('inline');
});

test('receipt download honours explicit download=1 query parameter', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    Storage::disk('local')->put('payment-receipts/proof.jpg', 'fake-image-bytes');

    $order = makeReceiptOrder();

    $signedUrl = URL::temporarySignedRoute(
        'storefront.checkout.receipt.download',
        now()->addHours(24),
        [
            'order' => $order->id,
            'hash' => $order->paymentReceiptSignatureHash(),
            'download' => 1,
        ],
    );

    $response = $this->get($signedUrl);

    $response->assertOk();
    expect($response->headers->get('Content-Disposition'))->toStartWith('attachment');
});

test('receipt download rejects requests without a valid signature', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    Storage::disk('local')->put('payment-receipts/proof.jpg', 'fake-image-bytes');

    $order = makeReceiptOrder();

    $this->get("/payment-receipts/{$order->id}")->assertForbidden();

    $otherUser = User::factory()->create(['role' => UserRole::Customer]);
    $this->actingAs($otherUser)
        ->get("/payment-receipts/{$order->id}")
        ->assertForbidden();
});

test('checkout confirmation payload exposes receipt type and admin whatsapp url', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    Storage::disk('local')->put('payment-receipts/proof.jpg', 'fake-image-bytes');

    SiteSetting::query()->create(['admin_whatsapp' => '081234567890']);

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $order = makeReceiptOrder(['user_id' => $customer->id, 'customer_email' => $customer->email]);

    $this->actingAs($customer)
        ->get("/id/checkout/confirmation/{$order->code}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('storefront/checkout-confirmation')
            ->where('order.payment_receipt_type', 'image')
            ->where('order.admin_whatsapp_url', fn (?string $url): bool => $url !== null
                && str_starts_with($url, 'https://wa.me/6281234567890?text=')
                && str_contains(urldecode($url), $order->code)));
});

test('checkout confirmation payload marks pdf receipts and bilingual whatsapp template', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    Storage::disk('local')->put('payment-receipts/proof.pdf', 'fake-pdf-bytes');

    SiteSetting::query()->create(['admin_whatsapp' => '081234567890']);

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $order = makeReceiptOrder([
        'user_id' => $customer->id,
        'customer_email' => $customer->email,
        'payment_receipt_path' => 'payment-receipts/proof.pdf',
        'locale' => 'en',
    ]);

    $this->actingAs($customer)
        ->get("/en/checkout/confirmation/{$order->code}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('storefront/checkout-confirmation')
            ->where('order.payment_receipt_type', 'pdf')
            ->where('order.admin_whatsapp_url', fn (?string $url): bool => $url !== null
                && str_contains(urldecode($url), 'accidentally uploaded the wrong payment proof')));
});

test('checkout confirmation admin whatsapp url includes items, variant, qty, totals, and edge-case fallbacks', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    Storage::disk('local')->put('payment-receipts/proof.jpg', 'fake-image-bytes');

    SiteSetting::query()->create(['admin_whatsapp' => '081234567890']);

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $order = makeReceiptOrder([
        'user_id' => $customer->id,
        'customer_email' => $customer->email,
        'subtotal' => 820000,
        'discount_total' => 50000,
        'shipping_total' => 20000,
        'grand_total' => 790000,
    ]);

    $order->items()->create([
        'product_id' => null,
        'product_variant_id' => null,
        'product_name' => 'Abaya Medina',
        'variant_name' => 'Navy - M',
        'sku' => 'ABM-NV-M',
        'unit_price' => 350000,
        'quantity' => 2,
        'line_total' => 700000,
    ]);

    $order->items()->create([
        'product_id' => null,
        'product_variant_id' => null,
        'product_name' => 'Pashmina Silk',
        'variant_name' => '',
        'sku' => '',
        'unit_price' => 120000,
        'quantity' => 1,
        'line_total' => 120000,
    ]);

    $this->actingAs($customer)
        ->get("/id/checkout/confirmation/{$order->code}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('storefront/checkout-confirmation')
            ->where('order.admin_whatsapp_url', function (?string $url): bool {
                if ($url === null || ! str_contains($url, '%0A')) {
                    return false;
                }

                $decoded = rawurldecode($url);

                return str_contains($decoded, 'Daftar Produk:')
                    && str_contains($decoded, '1. Abaya Medina (Navy - M) [SKU: ABM-NV-M]')
                    && str_contains($decoded, '2 x Rp 350.000 = Rp 700.000')
                    && str_contains($decoded, '2. Pashmina Silk')
                    && ! str_contains($decoded, 'Pashmina Silk ()')
                    && str_contains($decoded, '1 x Rp 120.000 = Rp 120.000')
                    && str_contains($decoded, 'Subtotal: Rp 820.000')
                    && str_contains($decoded, 'Diskon: -Rp 50.000')
                    && str_contains($decoded, 'Ongkos Kirim: Rp 20.000')
                    && str_contains($decoded, 'Total Belanja: Rp 790.000');
            }));
});

test('order whatsapp summary caps long item lists with remaining count', function (): void {
    $order = makeReceiptOrder([
        'subtotal' => 1200000,
        'grand_total' => 1200000,
    ]);

    for ($i = 1; $i <= 12; $i++) {
        $order->items()->create([
            'product_name' => "Produk {$i}",
            'variant_name' => 'All Size',
            'sku' => "SKU-{$i}",
            'unit_price' => 100000,
            'quantity' => 1,
            'line_total' => 100000,
        ]);
    }

    $summaryId = $order->formatWhatsAppItemsSummary('id', 10);
    $summaryEn = $order->formatWhatsAppItemsSummary('en', 10);

    expect($summaryId)
        ->toContain('10. Produk 10 (All Size) [SKU: SKU-10]')
        ->not->toContain('11. Produk 11')
        ->toContain('... dan 2 produk lainnya')
        ->and($summaryEn)
        ->toContain('... and 2 more item(s)');
});
