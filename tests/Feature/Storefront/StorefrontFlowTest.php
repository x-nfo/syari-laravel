<?php

use App\Enums\OrderState;
use App\Enums\UserRole;
use App\Mail\AdminPaymentReceiptMail;
use App\Mail\AwaitingPaymentMail;
use App\Mail\ContactFormMail;
use App\Models\Article;
use App\Models\Collection;
use App\Models\Facet;
use App\Models\FacetValue;
use App\Models\NewsletterSubscription;
use App\Models\Order;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SiteSetting;
use App\Models\User;
use App\Models\WishlistItem;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

test('localized storefront, legacy 301 redirects, and dynamic sitemap work properly', function (): void {
    $collection = Collection::query()->create([
        'slug' => 'gamis-syari',
        'name' => ['id' => 'Gamis Syari', 'en' => 'Syari Dresses'],
    ]);

    $product = Product::query()->create([
        'slug' => 'abaya-zahra',
        'name' => ['id' => 'Abaya Zahra', 'en' => 'Zahra Abaya'],
    ]);
    $product->collections()->attach($collection->id);

    ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'ZHR-M',
        'name' => ['id' => 'Ukuran M', 'en' => 'Size M'],
        'price' => 450000,
        'stock_on_hand' => 10,
    ]);

    Article::query()->create([
        'slug' => 'tips-merawat-gamis',
        'title' => 'Tips Merawat Gamis',
        'body' => '<p>Cuci lembut dengan tangan.</p>',
        'is_published' => true,
        'published_at' => now(),
    ]);

    $this->get('/')->assertRedirect('/id');
    $this->get('/id')->assertOk();
    $this->get('/en')->assertOk();
    $this->get('/id/collections/gamis-syari')->assertOk();
    $this->get('/id/products/abaya-zahra')->assertOk();
    $this->get('/id/blog')->assertOk();
    $this->get('/id/blog/tips-merawat-gamis')->assertOk();
    $this->get('/id/search?q=zahra')->assertOk();

    // Legacy non-localized SEO redirects (301)
    $this->get('/products/abaya-zahra')->assertRedirect('/id/products/abaya-zahra')->assertStatus(301);
    $this->get('/collections/gamis-syari')->assertRedirect('/id/collections/gamis-syari')->assertStatus(301);

    // Dynamic XML sitemap
    $sitemap = $this->get('/sitemap.xml');
    $sitemap->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('/id/products/abaya-zahra')
        ->assertSee('/en/products/abaya-zahra')
        ->assertSee('/id/collections/gamis-syari')
        ->assertSee('/id/blog/tips-merawat-gamis');
});

test('full http storefront checkout, receipt upload, contact form, and newsletter flow', function (): void {
    Mail::fake();
    Storage::fake('public');
    config()->set('filesystems.default', 'public');

    $product = Product::query()->create([
        'slug' => 'khimar-safiya',
        'name' => ['id' => 'Khimar Safiya', 'en' => 'Safiya Khimar'],
        'weight' => 300,
    ]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'SFY-01',
        'name' => ['id' => 'Hitam', 'en' => 'Black'],
        'price' => 185000,
        'stock_on_hand' => 5,
    ]);

    config()->set('services.rajaongkir.api_key', 'test-rajaongkir-key');
    config()->set('services.rajaongkir.origin_id', 6186);
    Http::fake([
        'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => Http::response([
            'meta' => ['code' => 200, 'status' => 'success', 'message' => 'ok'],
            'data' => [
                ['name' => 'JNE', 'service' => 'REG', 'description' => 'Reguler', 'cost' => 15000, 'etd' => '2-3 days'],
            ],
        ]),
    ]);

    // Add to cart -> view cart -> checkout
    $this->post('/api/cart/items', ['variant_id' => $variant->id, 'quantity' => 2])->assertRedirect();
    $this->get('/id/cart')->assertOk();
    $this->get('/id/checkout')->assertOk();

    $response = $this->post('/id/checkout', [
        'customer_name' => 'Maryam',
        'customer_email' => 'maryam@example.com',
        'customer_phone' => '081234567890',
        'street_line1' => 'Jl. Kemang Selatan No. 5',
        'city' => 'Jakarta Selatan',
        'province' => 'DKI Jakarta',
        'postal_code' => '12730',
        'rajaongkir_destination_id' => '12345',
        'shipping_courier' => 'jne',
        'shipping_service' => 'REG',
        'shipping_cost' => 15000,
    ]);

    $order = Order::query()->where('customer_email', 'maryam@example.com')->firstOrFail();
    $response->assertRedirect("/id/checkout/confirmation/{$order->code}");
    expect($order->grand_total)->toBe(385000);
    Mail::assertQueued(AwaitingPaymentMail::class);

    // Confirmation page + Upload payment receipt
    $guestUser = User::query()->where('email', 'maryam@example.com')->firstOrFail();
    $this->actingAs($guestUser);
    $this->get("/id/checkout/confirmation/{$order->code}")->assertOk();

    $this->post("/id/checkout/confirmation/{$order->code}/receipt", [
        'receipt' => UploadedFile::fake()->image('transfer-bsi.jpg'),
    ])->assertRedirect("/id/checkout/success/{$order->code}");

    expect($order->refresh()->state)->toBe(OrderState::PaymentSubmitted);
    Mail::assertQueued(AdminPaymentReceiptMail::class);

    // Contact form -> queues ContactFormMail
    $this->post('/id/contact', [
        'name' => 'Khadijah',
        'email' => 'khadijah@example.com',
        'subject' => 'Tanya Ukuran',
        'message' => 'Apakah tersedia size XL?',
    ])->assertRedirect();
    Mail::assertQueued(ContactFormMail::class);

    // Newsletter subscription
    $this->post('/api/newsletter', ['email' => 'news@example.com'])->assertRedirect();
    expect(NewsletterSubscription::query()->where('email', 'news@example.com')->exists())->toBeTrue();
});

test('customer cancel endpoint stores reason and rejects payment_submitted orders', function (): void {
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    $product = Product::query()->create([
        'slug' => 'abaya-cancel',
        'name' => ['id' => 'Abaya Cancel', 'en' => 'Cancel Abaya'],
    ]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'CNL-01',
        'name' => ['id' => 'M', 'en' => 'M'],
        'price' => 250000,
        'stock_on_hand' => 5,
        'track_inventory' => true,
    ]);

    $cartService = app(CartService::class);
    $cart = $cartService->resolve($customer, null);
    $cartService->addItem($cart, $variant, 2);

    $order = app(CheckoutService::class)->placeOrder($cart, [
        'customer_email' => $customer->email,
        'customer_name' => $customer->name,
        'shipping_address' => ['street_line1' => 'Jl. Merdeka', 'city' => 'Bandung'],
    ], $customer);

    expect($variant->refresh()->stock_on_hand)->toBe(3);

    $this->actingAs($customer)
        ->post("/id/checkout/confirmation/{$order->code}/cancel", [
            'cancel_reason' => 'Ingin mengganti kode promo',
        ])
        ->assertRedirect();

    $order->refresh();
    expect($order->state)->toBe(OrderState::Cancelled)
        ->and($order->cancel_reason)->toBe('Ingin mengganti kode promo')
        ->and($variant->refresh()->stock_on_hand)->toBe(5);

    // payment_submitted orders cannot be cancelled by the customer
    $cartService->addItem($cart, $variant, 1);
    $submittedOrder = app(CheckoutService::class)->placeOrder(
        $cartService->resolve($customer, null),
        [
            'customer_email' => $customer->email,
            'customer_name' => $customer->name,
            'shipping_address' => ['street_line1' => 'Jl. Merdeka', 'city' => 'Bandung'],
        ],
        $customer,
    );

    $submittedOrder->forceFill(['state' => OrderState::PaymentSubmitted])->save();

    $this->actingAs($customer)
        ->post("/id/checkout/confirmation/{$submittedOrder->code}/cancel", [
            'cancel_reason' => 'Coba batalkan',
        ])
        ->assertRedirect()
        ->assertSessionHas('error');

    expect($submittedOrder->refresh()->state)->toBe(OrderState::PaymentSubmitted);
});

test('under construction mode redirects visitors but allows admins', function (): void {
    SiteSetting::current()->update(['under_construction' => true]);

    $this->get('/id')->assertRedirect('/id/under-construction');
    $this->get('/id/under-construction')
        ->assertStatus(503)
        ->assertHeader('Retry-After');

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin)->get('/id')->assertOk();
});

test('product detail page returns scored related products excluding itself with promo pricing', function (): void {
    $collection = Collection::query()->create([
        'slug' => 'edisi-abaya',
        'name' => ['id' => 'Edisi Abaya', 'en' => 'Abaya Edition'],
        'is_active' => true,
    ]);

    $facet = Facet::query()->create([
        'code' => 'material',
        'name' => ['id' => 'Bahan', 'en' => 'Material'],
    ]);
    $silk = FacetValue::query()->create([
        'facet_id' => $facet->id,
        'code' => 'silk',
        'name' => ['id' => 'Silk', 'en' => 'Silk'],
    ]);

    $main = Product::query()->create([
        'slug' => 'abaya-utama',
        'name' => ['id' => 'Abaya Utama', 'en' => 'Main Abaya'],
        'is_enabled' => true,
    ]);
    $main->collections()->attach($collection->id);
    $main->facetValues()->attach($silk->id);
    $mainVariant = ProductVariant::query()->create([
        'product_id' => $main->id,
        'sku' => 'MAIN-01',
        'name' => ['id' => 'M', 'en' => 'M'],
        'price' => 450000,
        'stock_on_hand' => 3,
        'low_stock_threshold' => 5,
    ]);

    Page::query()->create([
        'slug' => 'size-guide',
        'title' => 'Panduan Ukuran',
        'body' => '<p>Size M: LD 102cm</p>',
        'is_published' => true,
    ]);

    $customer = User::factory()->create();
    WishlistItem::query()->create([
        'user_id' => $customer->id,
        'product_variant_id' => $mainVariant->id,
    ]);

    // Highest relevance: shares BOTH collection and facet + has compare_at_price
    $bestMatch = Product::query()->create([
        'slug' => 'abaya-silk-terkait',
        'name' => ['id' => 'Abaya Silk Terkait', 'en' => 'Related Silk Abaya'],
        'is_enabled' => true,
    ]);
    $bestMatch->collections()->attach($collection->id);
    $bestMatch->facetValues()->attach($silk->id);
    ProductVariant::query()->create([
        'product_id' => $bestMatch->id,
        'sku' => 'REL-BEST',
        'name' => ['id' => 'M', 'en' => 'M'],
        'price' => 360000,
        'compare_at_price' => 450000,
        'stock_on_hand' => 8,
    ]);

    // Medium relevance: shares only collection
    $collectionMatch = Product::query()->create([
        'slug' => 'abaya-koleksi-sama',
        'name' => ['id' => 'Abaya Koleksi Sama', 'en' => 'Same Collection Abaya'],
        'is_enabled' => true,
    ]);
    $collectionMatch->collections()->attach($collection->id);
    ProductVariant::query()->create([
        'product_id' => $collectionMatch->id,
        'sku' => 'REL-COL',
        'name' => ['id' => 'M', 'en' => 'M'],
        'price' => 380000,
        'stock_on_hand' => 5,
    ]);

    // Fallback catalog item: no shared collection or facet
    $fallback = Product::query()->create([
        'slug' => 'khimar-lainnya',
        'name' => ['id' => 'Khimar Lainnya', 'en' => 'Other Khimar'],
        'is_enabled' => true,
    ]);
    ProductVariant::query()->create([
        'product_id' => $fallback->id,
        'sku' => 'REL-FB',
        'name' => ['id' => 'All Size', 'en' => 'All Size'],
        'price' => 150000,
        'stock_on_hand' => 5,
    ]);

    $this->actingAs($customer)
        ->get('/id/products/abaya-utama')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.material', 'Silk')
            ->where('product.size_guide_html', '<p>Size M: LD 102cm</p>')
            ->where('product.wishlisted_variant_ids', [$mainVariant->id])
            ->where('product.cart_items', [])
            ->where('product.variants.0.is_low_stock', true)
            ->has('relatedProducts', 3)
            ->where('relatedProducts.0.slug', 'abaya-silk-terkait')
            ->where('relatedProducts.0.has_discount', true)
            ->where('relatedProducts.0.original_price', 450000)
            ->where('relatedProducts.1.slug', 'abaya-koleksi-sama')
            ->where('relatedProducts.2.slug', 'khimar-lainnya'));

    // Adding the variant to cart exposes synced cart_items on the product page AND cartDrawer + flash.cart_added in Inertia props
    $this->actingAs($customer)
        ->post('/api/cart/items', ['variant_id' => $mainVariant->id, 'quantity' => 2])
        ->assertRedirect()
        ->assertSessionHas('cart_added.variant_id', $mainVariant->id);

    $this->actingAs($customer)
        ->get('/id/products/abaya-utama')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('product.cart_items', 1)
            ->where('product.cart_items.0.variant_id', $mainVariant->id)
            ->where('product.cart_items.0.quantity', 2)
            ->where('cartDrawer.item_count', 2)
            ->has('cartDrawer.items', 1)
            ->where('cartDrawer.items.0.variant_id', $mainVariant->id)
            ->where('cartDrawer.items.0.quantity', 2));
});
