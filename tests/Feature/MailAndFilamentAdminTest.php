<?php

use App\Enums\UserRole;
use App\Mail\AdminPaymentReceiptMail;
use App\Mail\AwaitingPaymentMail;
use App\Mail\ContactFormMail;
use App\Mail\OrderCancelledMail;
use App\Mail\PaymentReceivedMail;
use App\Models\Article;
use App\Models\HeroBanner;
use App\Models\PopupBanner;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PromoBanner;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\BankTransferService;
use App\Services\CancelOrderAction;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

test('order lifecycle events queue all brevo transactional emails', function (): void {
    Mail::fake();
    Storage::fake('public');

    SiteSetting::current()->update([
        'admin_email' => 'admin-notify@karimasyari.com',
        'bank_name' => 'Bank Syariah Indonesia (BSI)',
        'bank_account_number' => '7106130177',
        'bank_account_holder' => 'Karina Purbasari',
    ]);

    $product = Product::query()->create(['slug' => 'dress-mail', 'name' => ['id' => 'Dress Mail', 'en' => 'Mail Dress']]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'MAIL-001',
        'name' => ['id' => 'Dress Mail - M', 'en' => 'Mail Dress - M'],
        'price' => 300000,
        'stock_on_hand' => 10,
    ]);

    $cartService = app(CartService::class);
    $cart = $cartService->resolve(null, 'mail-guest-session');
    $cartService->addItem($cart, $variant, 1);

    $order = app(CheckoutService::class)->placeOrder($cart, [
        'customer_email' => 'fatimah@example.com',
        'customer_name' => 'Fatimah',
        'shipping_address' => ['street_line1' => 'Jl. Melati', 'city' => 'Bandung'],
        'locale' => 'id',
        'session_id' => 'mail-guest-session',
    ]);

    Mail::assertQueued(AwaitingPaymentMail::class, function (AwaitingPaymentMail $mail) use ($order): bool {
        $html = $mail->render();

        return $mail->hasTo('fatimah@example.com')
            && str_contains($html, $order->code)
            && str_contains($html, '7106130177')
            && str_contains($html, 'AKTIFKAN AKUN');
    });

    // Customer uploads receipt -> queues AdminPaymentReceiptMail
    $bankTransfer = app(BankTransferService::class);
    $submitted = $bankTransfer->uploadReceipt($order, UploadedFile::fake()->image('proof.jpg'), 'public');

    Mail::assertQueued(AdminPaymentReceiptMail::class, function (AdminPaymentReceiptMail $mail) use ($order): bool {
        $html = $mail->render();

        return $mail->hasTo('admin-notify@karimasyari.com')
            && str_contains($html, $order->code);
    });

    // Admin verifies -> queues PaymentReceivedMail
    $bankTransfer->verifyPayment($submitted);
    Mail::assertQueued(PaymentReceivedMail::class, fn (PaymentReceivedMail $mail): bool => $mail->hasTo('fatimah@example.com'));

    // Separate cancelled order -> queues OrderCancelledMail
    $cart2 = $cartService->resolve(null, 'mail-cancel-session');
    $cartService->addItem($cart2, $variant, 1);
    $order2 = app(CheckoutService::class)->placeOrder($cart2, [
        'customer_email' => 'zainab@example.com',
        'customer_name' => 'Zainab',
        'shipping_address' => ['street_line1' => 'Jl. Anggrek', 'city' => 'Surabaya'],
        'session_id' => 'mail-cancel-session',
    ]);
    app(CancelOrderAction::class)->execute($order2, sessionId: 'mail-cancel-session');

    Mail::assertQueued(OrderCancelledMail::class, fn (OrderCancelledMail $mail): bool => $mail->hasTo('zainab@example.com'));

    // Contact form mail renders cleanly with replyTo
    $contactMail = new ContactFormMail('Nadia', 'nadia@example.com', 'Halo, tanya stok gamis.', 'Stok Produk');
    expect($contactMail->render())->toContain('Halo, tanya stok gamis.')
        ->and($contactMail->envelope()->replyTo[0]->address)->toBe('nadia@example.com');
});

test('filament admin panel allows admins and blocks customers', function (): void {
    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($customer)->get('/admin')->assertRedirect('/admin/login');

    $this->actingAs($admin)->get('/admin')->assertOk();
    $this->actingAs($admin)->get('/admin/orders')->assertOk();
    $this->actingAs($admin)->get('/admin/products')->assertOk();
    $this->actingAs($admin)->get('/admin/collections')->assertOk();
    $this->actingAs($admin)->get('/admin/size-guides')->assertOk();
    $this->actingAs($admin)->get('/admin/size-guides/create')->assertOk();
    $this->actingAs($admin)->get('/admin/promotions')->assertOk();
    $this->actingAs($admin)->get('/admin/articles')->assertOk();
    $this->actingAs($admin)->get('/admin/hero-banners')->assertOk();
    $this->actingAs($admin)->get('/admin/hero-banners/create')->assertOk()->assertDontSee('(R2)');
    $this->actingAs($admin)->get('/admin/promo-banners')->assertOk();
    $this->actingAs($admin)->get('/admin/promo-banners/create')->assertOk()->assertDontSee('(R2)');
    $this->actingAs($admin)->get('/admin/popup-banners')->assertOk();
    $this->actingAs($admin)->get('/admin/popup-banners/create')->assertOk()->assertDontSee('(R2)');
    $this->actingAs($admin)->get('/admin/articles/create')->assertOk();
    $this->actingAs($admin)->get('/admin/site-settings')->assertOk();
    $this->actingAs($admin)->get('/admin/raja-ongkir-shipping')->assertOk();
});

test('local uploaded banner and article images resolve cleanly to public storage urls on storefront', function (): void {
    HeroBanner::query()->create([
        'headline' => 'Koleksi Ramadhan',
        'image_url' => 'banners/hero/ramadhan-desktop.jpg',
        'mobile_image_url' => null,
        'is_active' => true,
        'sort_order' => 1,
    ]);

    PromoBanner::query()->create([
        'title' => 'Promo Payday',
        'image_url' => 'banners/promo/payday.jpg',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    PopupBanner::query()->create([
        'title' => 'Voucher Member Baru',
        'image_url' => 'banners/popup/welcome.jpg',
        'is_active' => true,
    ]);

    Article::query()->create([
        'slug' => 'tips-merawat-abaya',
        'title' => 'Tips Merawat Abaya',
        'body' => '<p>Konten artikel.</p>',
        'featured_image' => 'articles/abaya-care.jpg',
        'is_published' => true,
        'published_at' => now(),
    ]);

    $this->get('/id')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('heroBanners.0.image_url', fn (string $url): bool => str_contains($url, '/storage/banners/hero/ramadhan-desktop.jpg'))
            ->where('promoBanners.0.image_url', fn (string $url): bool => str_contains($url, '/storage/banners/promo/payday.jpg'))
            ->where('popupBanner.image_url', fn (string $url): bool => str_contains($url, '/storage/banners/popup/welcome.jpg')));

    $this->get('/id/blog/tips-merawat-abaya')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('article.featured_image', fn (string $url): bool => str_contains($url, '/storage/articles/abaya-care.jpg')));
});
