<?php

use App\Enums\PromotionType;
use App\Enums\UserRole;
use App\Filament\Pages\SiteSettingsPage;
use App\Mail\AwaitingPaymentMail;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

test('admin can enable and disable tax settings from SiteSettingsPage and sync to storefront', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    $this->get('/admin/site-settings')
        ->assertOk()
        ->assertSee('Pajak (PPN)');

    // Enable tax (11% Inclusive)
    Livewire::test(SiteSettingsPage::class)
        ->fillForm([
            'store_name' => 'Karima Syari',
            'bank_name' => 'Bank Syariah Indonesia (BSI)',
            'bank_account_number' => '7106130177',
            'bank_account_holder' => 'Karina Purbasari',
            'payment_expiry_hours' => 24,
            'admin_email' => 'ops@karimasyari.com',
            'tax_enabled' => true,
            'tax_name' => 'PPN',
            'tax_rate' => 11,
            'tax_inclusive' => true,
            'tax_on_shipping' => false,
            'tax_id_number' => '01.234.567.8-012.000',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $enabled = SiteSetting::current();
    expect($enabled->tax_enabled)->toBeTrue()
        ->and($enabled->tax_name)->toBe('PPN')
        ->and($enabled->tax_rate)->toBe(11.0)
        ->and($enabled->tax_inclusive)->toBeTrue()
        ->and($enabled->tax_on_shipping)->toBeFalse()
        ->and($enabled->tax_id_number)->toBe('01.234.567.8-012.000');

    $this->get('/id')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('siteSettings.tax_enabled', true)
            ->where('siteSettings.tax_name', 'PPN')
            ->where('siteSettings.tax_rate', 11)
            ->where('siteSettings.tax_inclusive', true)
            ->where('siteSettings.tax_id_number', '01.234.567.8-012.000'));

    // Disable tax again (Non-PKP mode)
    Livewire::test(SiteSettingsPage::class)
        ->fillForm([
            'store_name' => 'Karima Syari',
            'bank_name' => 'Bank Syariah Indonesia (BSI)',
            'bank_account_number' => '7106130177',
            'bank_account_holder' => 'Karina Purbasari',
            'payment_expiry_hours' => 24,
            'admin_email' => 'ops@karimasyari.com',
            'tax_enabled' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(SiteSetting::current()->tax_enabled)->toBeFalse();
});

test('tax-inclusive mode calculates DPP and PPN after discounts without inflating grand total', function (): void {
    Mail::fake();

    SiteSetting::current()->update([
        'tax_enabled' => true,
        'tax_name' => 'PPN',
        'tax_rate' => 11.00,
        'tax_inclusive' => true,
        'tax_on_shipping' => false,
    ]);

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $product = Product::query()->create(['slug' => 'abaya-tax-inc', 'name' => ['id' => 'Abaya Tax Inc']]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'TAX-INC-1',
        'name' => ['id' => 'M'],
        'price' => 333000,
        'stock_on_hand' => 10,
    ]);

    Promotion::query()->create([
        'code' => 'POTONG111K',
        'name' => 'Diskon 111rb',
        'type' => PromotionType::FixedOrder,
        'discount_value' => 111000,
        'is_active' => true,
    ]);

    $cartService = app(CartService::class);
    $cart = $cartService->resolve($customer, null);
    $cartService->addItem($cart, $variant, 1);
    $cartService->applyCoupon($cart, 'POTONG111K', $customer);
    $cartService->setShipping($cart, '6186', 'jne', 'REG', 20000, '2 hari');

    // Net items = 333.000 - 111.000 = 222.000
    // Inclusive PPN 11%: tax = round(222000 * 11 / 111) = 22.000, DPP = 200.000, grand_total = 222.000 + 20.000 = 242.000
    $summary = $cartService->summarize($cart, $customer->email, $customer->id);
    expect($summary['tax_enabled'])->toBeTrue()
        ->and($summary['tax_inclusive'])->toBeTrue()
        ->and($summary['taxable_amount'])->toBe(200000)
        ->and($summary['tax_total'])->toBe(22000)
        ->and($summary['grand_total'])->toBe(242000);

    $order = app(CheckoutService::class)->placeOrder($cart, [
        'customer_email' => $customer->email,
        'customer_name' => $customer->name,
        'shipping_address' => ['street_line1' => 'Jl. Tax', 'city' => 'Jakarta'],
        'locale' => 'id',
    ], $customer);

    expect($order->tax_enabled)->toBeTrue()
        ->and($order->tax_inclusive)->toBeTrue()
        ->and($order->tax_rate)->toBe(11.0)
        ->and($order->taxable_amount)->toBe(200000)
        ->and($order->tax_total)->toBe(22000)
        ->and($order->grand_total)->toBe(242000);

    Mail::assertQueued(AwaitingPaymentMail::class, function (AwaitingPaymentMail $mail): bool {
        $html = $mail->render();

        return str_contains($html, 'Termasuk PPN 11%')
            && str_contains($html, '22.000')
            && str_contains($html, '200.000');
    });
});

test('tax-exclusive mode adds tax after discounts, supports tax_on_shipping, and preserves immutable order snapshots', function (): void {
    Mail::fake();

    SiteSetting::current()->update([
        'tax_enabled' => true,
        'tax_name' => 'PPN',
        'tax_rate' => 11.00,
        'tax_inclusive' => false,
        'tax_on_shipping' => false,
    ]);

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $product = Product::query()->create(['slug' => 'gamis-tax-exc', 'name' => ['id' => 'Gamis Tax Exc']]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'TAX-EXC-1',
        'name' => ['id' => 'L'],
        'price' => 300000,
        'stock_on_hand' => 10,
    ]);

    Promotion::query()->create([
        'code' => 'DISC100K',
        'name' => 'Diskon 100rb',
        'type' => PromotionType::FixedOrder,
        'discount_value' => 100000,
        'is_active' => true,
    ]);

    $cartService = app(CartService::class);
    $cart = $cartService->resolve($customer, null);
    $cartService->addItem($cart, $variant, 1);
    $cartService->applyCoupon($cart, 'DISC100K', $customer);
    $cartService->setShipping($cart, '6186', 'jne', 'REG', 20000, '2 hari');

    // Net items = 300.000 - 100.000 = 200.000; Exclusive PPN 11% = 22.000; Grand total = 200.000 + 22.000 + 20.000 = 242.000
    $summary = $cartService->summarize($cart, $customer->email, $customer->id);
    expect($summary['taxable_amount'])->toBe(200000)
        ->and($summary['tax_total'])->toBe(22000)
        ->and($summary['grand_total'])->toBe(242000);

    // Storefront cart & checkout expose accurate tax breakdown
    $this->actingAs($customer)
        ->get('/id/cart')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('summary.tax_enabled', true)
            ->where('summary.tax_inclusive', false)
            ->where('summary.taxable_amount', 200000)
            ->where('summary.tax_total', 22000)
            ->where('summary.grand_total', 242000));

    $order = app(CheckoutService::class)->placeOrder($cart, [
        'customer_email' => $customer->email,
        'customer_name' => $customer->name,
        'shipping_address' => ['street_line1' => 'Jl. Sudirman', 'city' => 'Jakarta'],
        'locale' => 'id',
    ], $customer);

    expect($order->tax_enabled)->toBeTrue()
        ->and($order->tax_inclusive)->toBeFalse()
        ->and($order->tax_rate)->toBe(11.0)
        ->and($order->taxable_amount)->toBe(200000)
        ->and($order->tax_total)->toBe(22000)
        ->and($order->grand_total)->toBe(242000)
        ->and($order->items->first()?->tax_rate)->toBe(11.0)
        ->and($order->items->first()?->tax_amount)->toBe(22000);

    // Admin later changes tax rate to 12% and disables tax -> historical order snapshot MUST NOT change
    SiteSetting::current()->update([
        'tax_enabled' => false,
        'tax_rate' => 12.00,
    ]);

    $freshOrder = $order->refresh();
    expect($freshOrder->tax_enabled)->toBeTrue()
        ->and($freshOrder->tax_rate)->toBe(11.0)
        ->and($freshOrder->taxable_amount)->toBe(200000)
        ->and($freshOrder->tax_total)->toBe(22000)
        ->and($freshOrder->grand_total)->toBe(242000);

    // Turning on tax_on_shipping includes shipping in tax base
    SiteSetting::current()->update([
        'tax_enabled' => true,
        'tax_rate' => 10.00,
        'tax_inclusive' => false,
        'tax_on_shipping' => true,
    ]);

    $cart2 = $cartService->resolve($customer, null);
    $cartService->addItem($cart2, $variant, 1); // 300.000
    $cartService->setShipping($cart2, '6186', 'jne', 'REG', 20000, '2 hari');

    // Taxable = 300.000 + 20.000 = 320.000; 10% = 32.000; Grand total = 352.000
    $summary2 = $cartService->summarize($cart2, $customer->email, $customer->id);
    expect($summary2['taxable_amount'])->toBe(320000)
        ->and($summary2['tax_total'])->toBe(32000)
        ->and($summary2['grand_total'])->toBe(352000);
});
