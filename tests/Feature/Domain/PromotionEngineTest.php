<?php

use App\Enums\PromotionType;
use App\Enums\UserRole;
use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\User;
use App\Services\CancelOrderAction;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Support\Facades\Mail;

test('percentage cap, collection targeting, automatic promotion, and shipping discount work accurately', function (): void {
    Mail::fake();

    $collection = Collection::query()->create([
        'slug' => 'ramadhan-edition',
        'name' => ['id' => 'Edisi Ramadhan', 'en' => 'Ramadhan Edition'],
        'is_active' => true,
    ]);

    $product = Product::query()->create([
        'slug' => 'abaya-ramadhan-promo',
        'name' => ['id' => 'Abaya Ramadhan', 'en' => 'Ramadhan Abaya'],
    ]);
    $product->collections()->attach($collection->id);

    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'PRM-001',
        'name' => ['id' => 'Black / M', 'en' => 'Black / M'],
        'price' => 500000,
        'stock_on_hand' => 20,
    ]);

    $otherProduct = Product::query()->create([
        'slug' => 'khimar-regular',
        'name' => ['id' => 'Khimar Reguler', 'en' => 'Regular Khimar'],
    ]);
    $otherVariant = ProductVariant::query()->create([
        'product_id' => $otherProduct->id,
        'sku' => 'PRM-002',
        'name' => ['id' => 'Ivory', 'en' => 'Ivory'],
        'price' => 200000,
        'stock_on_hand' => 20,
    ]);

    // 1. Percentage promo with max_discount_amount cap (20% of 1,000,000 = 200,000 -> capped at 100,000)
    Promotion::query()->create([
        'code' => 'cap20',
        'name' => 'Diskon 20% Maks 100rb',
        'type' => PromotionType::PercentageOrder,
        'discount_value' => 20,
        'max_discount_amount' => 100000,
        'is_active' => true,
    ]);

    $cartService = app(CartService::class);
    $cart = $cartService->resolve(null, 'promo-cap-session');
    $cartService->addItem($cart, $variant, 2); // 1,000,000
    $cartService->applyCoupon($cart, 'cap20');

    $summary = $cartService->summarize($cart->refresh());
    expect($summary['discount_total'])->toBe(100000)
        ->and($summary['grand_total'])->toBe(900000)
        ->and($summary['promotion']?->code)->toBe('CAP20');

    // 2. Collection-targeted percentage promo rejects cart without qualifying items and applies only to matching collection
    Promotion::query()->create([
        'code' => 'RAMADHAN15',
        'name' => 'Diskon 15% Koleksi Ramadhan',
        'type' => PromotionType::SpecificProductsPercentage,
        'discount_value' => 15,
        'target_collection_ids' => [$collection->id],
        'is_active' => true,
    ]);

    $nonQualifyingCart = $cartService->resolve(null, 'promo-non-qualifying');
    $cartService->addItem($nonQualifyingCart, $otherVariant, 1);
    expect(fn () => $cartService->applyCoupon($nonQualifyingCart, 'RAMADHAN15'))
        ->toThrow(DomainException::class);

    $cartService->addItem($nonQualifyingCart, $variant, 1); // 500,000 (qualifying) + 200,000 (non-qualifying)
    $cartService->applyCoupon($nonQualifyingCart->refresh(), 'RAMADHAN15');
    $colSummary = $cartService->summarize($nonQualifyingCart->refresh());
    expect($colSummary['discount_total'])->toBe(75000) // 15% of 500,000 only
        ->and($colSummary['grand_total'])->toBe(625000);

    // 3. Automatic promotion (code = null) auto-applies when no coupon is entered
    Promotion::query()->create([
        'code' => null,
        'name' => 'Payday Auto Potong 30rb',
        'type' => PromotionType::FixedOrder,
        'discount_value' => 30000,
        'min_order_amount' => 400000,
        'is_active' => true,
    ]);

    $autoCart = $cartService->resolve(null, 'promo-auto-session');
    $cartService->addItem($autoCart, $variant, 1); // 500,000
    $autoSummary = $cartService->summarize($autoCart->refresh());
    expect($autoSummary['is_automatic_promotion'])->toBeTrue()
        ->and($autoSummary['discount_total'])->toBe(30000)
        ->and($autoSummary['grand_total'])->toBe(470000);

    // 4. Shipping discount coupon reduces shipping up to cap (Rp 20.000 on Rp 25.000 shipping)
    //    AND stacks by default with active automatic order promo (Payday Auto Potong 30rb) -> total discount 50,000
    Promotion::query()->create([
        'code' => 'ONGKIR20',
        'name' => 'Potongan Ongkir 20rb',
        'type' => PromotionType::ShippingDiscount,
        'discount_value' => 20000,
        'min_order_amount' => 200000,
        'is_active' => true,
    ]);

    $shipCart = $cartService->resolve(null, 'promo-ship-session');
    $cartService->addItem($shipCart, $variant, 1); // 500,000
    $cartService->setShipping($shipCart, '8499', 'jne', 'REG', 25000, '2-3 days');
    $cartService->applyCoupon($shipCart->refresh(), 'ONGKIR20');
    $shipSummary = $cartService->summarize($shipCart->refresh());

    expect($shipSummary['shipping_discount'])->toBe(20000)
        ->and($shipSummary['order_discount'])->toBe(30000)
        ->and($shipSummary['discount_total'])->toBe(50000)
        ->and($shipSummary['grand_total'])->toBe(475000)
        ->and($shipSummary['applied_promotions'])->toHaveCount(2);
});

test('per-customer limit, atomic usage_limit lock, and quota restore on order cancel work end-to-end', function (): void {
    Mail::fake();

    $product = Product::query()->create([
        'slug' => 'gamis-kupon-quota',
        'name' => ['id' => 'Gamis Kuota', 'en' => 'Quota Gamis'],
    ]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'QTA-001',
        'name' => ['id' => 'M', 'en' => 'M'],
        'price' => 300000,
        'stock_on_hand' => 10,
    ]);

    $promo = Promotion::query()->create([
        'code' => 'WELCOME50',
        'name' => 'Voucher Member Baru 50rb',
        'type' => PromotionType::FixedOrder,
        'discount_value' => 50000,
        'usage_limit' => 2,
        'per_customer_limit' => 1,
        'is_active' => true,
    ]);

    $cartService = app(CartService::class);
    $checkout = app(CheckoutService::class);
    $cancelAction = app(CancelOrderAction::class);

    // First order by Aisyah succeeds -> usage_count becomes 1
    $cart1 = $cartService->resolve(null, 'quota-sess-1');
    $cartService->addItem($cart1, $variant, 1);
    $cartService->applyCoupon($cart1, 'WELCOME50');

    $order1 = $checkout->placeOrder($cart1->refresh(), [
        'customer_email' => 'aisyah@example.com',
        'customer_name' => 'Aisyah',
        'shipping_address' => ['street_line1' => 'Jl. Dahlia', 'city' => 'Jakarta'],
        'session_id' => 'quota-sess-1',
    ]);

    expect($order1->discount_total)->toBe(50000)
        ->and($promo->refresh()->usage_count)->toBe(1);

    // Second order by the SAME customer email using WELCOME50 is blocked by per_customer_limit=1
    $cart2 = $cartService->resolve(null, 'quota-sess-2');
    $cartService->addItem($cart2, $variant, 1);
    $cartService->applyCoupon($cart2, 'WELCOME50');

    expect(fn () => $checkout->placeOrder($cart2->refresh(), [
        'customer_email' => 'AISYAH@example.com',
        'customer_name' => 'Aisyah',
        'shipping_address' => ['street_line1' => 'Jl. Dahlia', 'city' => 'Jakarta'],
        'session_id' => 'quota-sess-2',
    ]))->toThrow(DomainException::class);

    expect($promo->refresh()->usage_count)->toBe(1);

    // Cancelling order1 restores usage_count back to 0 so Aisyah can reuse her welcome coupon!
    $cancelAction->execute($order1, reason: 'Dibatalkan', byAdmin: true);
    expect($promo->refresh()->usage_count)->toBe(0);

    $orderRetry = $checkout->placeOrder($cart2->refresh(), [
        'customer_email' => 'aisyah@example.com',
        'customer_name' => 'Aisyah',
        'shipping_address' => ['street_line1' => 'Jl. Dahlia', 'city' => 'Jakarta'],
        'session_id' => 'quota-sess-2',
    ]);

    expect($orderRetry->discount_total)->toBe(50000)
        ->and($promo->refresh()->usage_count)->toBe(1);

    // Filament Promotion create & edit pages render cleanly
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin)->get('/admin/promotions')->assertOk()->assertSee('WELCOME50');
    $this->actingAs($admin)->get('/admin/promotions/create')->assertOk();
    $this->actingAs($admin)->get("/admin/promotions/{$promo->id}/edit")->assertOk();
});

test('controlled waterfall stacking enforces mutual opt-in, audits order_promotions, restores all quotas on cancel, and respects exclude_sale_items', function (): void {
    Mail::fake();

    $product = Product::query()->create([
        'slug' => 'abaya-stacking-test',
        'name' => ['id' => 'Abaya Stacking', 'en' => 'Stacking Abaya'],
    ]);
    $regularVariant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'STK-REG',
        'name' => ['id' => 'Reguler', 'en' => 'Regular'],
        'price' => 500000,
        'stock_on_hand' => 20,
    ]);

    $saleProduct = Product::query()->create([
        'slug' => 'abaya-clearance-sale',
        'name' => ['id' => 'Abaya Sale', 'en' => 'Sale Abaya'],
    ]);
    $saleVariant = ProductVariant::query()->create([
        'product_id' => $saleProduct->id,
        'sku' => 'STK-SALE',
        'name' => ['id' => 'Sale', 'en' => 'Sale'],
        'price' => 300000,
        'compare_at_price' => 450000,
        'stock_on_hand' => 20,
    ]);

    // 1. Product auto promo 20% (default: combine_with_order=false, combine_with_shipping=true)
    $productPromo = Promotion::query()->create([
        'code' => null,
        'name' => 'Auto Produk 20%',
        'type' => PromotionType::SpecificProductsPercentage,
        'discount_value' => 20,
        'target_product_ids' => [$product->id],
        'is_active' => true,
    ]);

    // 2. Order coupon 10% (default: combine_with_product=false, combine_with_shipping=true)
    $orderCoupon = Promotion::query()->create([
        'code' => 'EXTRA10',
        'name' => 'Kupon Extra 10%',
        'type' => PromotionType::PercentageOrder,
        'discount_value' => 10,
        'per_customer_limit' => 1,
        'is_active' => true,
    ]);

    // 3. Automatic Shipping promo Rp 20.000 (default: combines with product & order)
    $shippingPromo = Promotion::query()->create([
        'code' => null,
        'name' => 'Subsidi Ongkir 20rb',
        'type' => PromotionType::ShippingDiscount,
        'discount_value' => 20000,
        'is_active' => true,
    ]);

    $cartService = app(CartService::class);
    $checkout = app(CheckoutService::class);
    $cancelAction = app(CancelOrderAction::class);

    $cart = $cartService->resolve(null, 'stacking-sess-1');
    $cartService->addItem($cart, $regularVariant, 1); // 500,000
    $cartService->setShipping($cart, '8499', 'jne', 'REG', 25000, '2-3 days');

    // Without coupon: Product auto promo (100,000) + Shipping auto promo (20,000) STACK by default!
    $autoOnlySummary = $cartService->summarize($cart->refresh());
    expect($autoOnlySummary['product_discount'])->toBe(100000)
        ->and($autoOnlySummary['shipping_discount'])->toBe(20000)
        ->and($autoOnlySummary['discount_total'])->toBe(120000)
        ->and($autoOnlySummary['grand_total'])->toBe(405000)
        ->and($autoOnlySummary['applied_promotions'])->toHaveCount(2);

    // Apply EXTRA10 while mutual opt-in is OFF -> EXTRA10 does NOT stack with Product auto promo (only EXTRA10 50k + Shipping 20k = 70k)
    $cartService->applyCoupon($cart->refresh(), 'EXTRA10');
    $nonStackSummary = $cartService->summarize($cart->refresh());
    expect($nonStackSummary['product_discount'])->toBe(0)
        ->and($nonStackSummary['order_discount'])->toBe(50000)
        ->and($nonStackSummary['shipping_discount'])->toBe(20000)
        ->and($nonStackSummary['discount_total'])->toBe(70000);

    // Turn on one-sided opt-in only -> still must NOT stack (requires mutual opt-in)
    $orderCoupon->update(['combine_with_product_discounts' => true]);
    $oneSidedSummary = $cartService->summarize($cart->refresh());
    expect($oneSidedSummary['product_discount'])->toBe(0)
        ->and($oneSidedSummary['order_discount'])->toBe(50000);

    // Enable mutual opt-in on productPromo too -> WATERFALL STACKING activates!
    // Product: 20% of 500,000 = 100,000 -> remaining 400,000
    // Order:   10% of 400,000 = 40,000 (waterfall, NOT 50,000!)
    // Shipping: 20,000 on 25,000 shipping
    // Total discount = 160,000 | Grand total = 500,000 + 25,000 - 160,000 = 365,000
    $productPromo->update(['combine_with_order_discounts' => true]);
    $stackedSummary = $cartService->summarize($cart->refresh());
    expect($stackedSummary['product_discount'])->toBe(100000)
        ->and($stackedSummary['order_discount'])->toBe(40000)
        ->and($stackedSummary['shipping_discount'])->toBe(20000)
        ->and($stackedSummary['discount_total'])->toBe(160000)
        ->and($stackedSummary['grand_total'])->toBe(365000)
        ->and($stackedSummary['applied_promotions'])->toHaveCount(3);

    // Checkout persists all 3 promos in order_promotions & increments usage_count on all 3
    $order = $checkout->placeOrder($cart->refresh(), [
        'customer_email' => 'hana@example.com',
        'customer_name' => 'Hana',
        'shipping_address' => ['street_line1' => 'Jl. Mawar', 'city' => 'Bandung'],
        'session_id' => 'stacking-sess-1',
    ]);

    expect($order->discount_total)->toBe(160000)
        ->and($order->grand_total)->toBe(365000)
        ->and($order->appliedPromotions)->toHaveCount(3)
        ->and($productPromo->refresh()->usage_count)->toBe(1)
        ->and($orderCoupon->refresh()->usage_count)->toBe(1)
        ->and($shippingPromo->refresh()->usage_count)->toBe(1);

    // Cancel order -> restores usage_count on ALL 3 promotions!
    $cancelAction->execute($order, reason: 'Batal uji', byAdmin: true);
    expect($productPromo->refresh()->usage_count)->toBe(0)
        ->and($orderCoupon->refresh()->usage_count)->toBe(0)
        ->and($shippingPromo->refresh()->usage_count)->toBe(0);

    // Exclude sale items protection: coupon with exclude_sale_items=true rejects cart containing only compare_at_price sale items
    Promotion::query()->create([
        'code' => 'NOSALE15',
        'name' => 'Diskon 15% Non-Sale',
        'type' => PromotionType::PercentageOrder,
        'discount_value' => 15,
        'exclude_sale_items' => true,
        'is_active' => true,
    ]);

    $saleOnlyCart = $cartService->resolve(null, 'stacking-sale-only');
    $cartService->addItem($saleOnlyCart, $saleVariant, 1);

    expect(fn () => $cartService->applyCoupon($saleOnlyCart->refresh(), 'NOSALE15'))
        ->toThrow(DomainException::class);

    // Add a regular non-sale item -> NOSALE15 applies ONLY to the regular item (15% of 500,000 = 75,000, excluding 300,000 sale item)
    $productPromo->update(['is_active' => false]);
    $shippingPromo->update(['is_active' => false]);
    $cartService->addItem($saleOnlyCart->refresh(), $regularVariant, 1);
    $cartService->applyCoupon($saleOnlyCart->refresh(), 'NOSALE15');
    $mixedSummary = $cartService->summarize($saleOnlyCart->refresh());

    expect($mixedSummary['discount_total'])->toBe(75000)
        ->and($mixedSummary['grand_total'])->toBe(725000);
});
