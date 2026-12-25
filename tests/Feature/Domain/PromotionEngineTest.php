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
use App\Services\PromotionService;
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

test('validateCouponForCart enforces waterfall min_order_amount for order and shipping coupons and exclude_sale_items after product discounts', function (): void {
    $regularProduct = Product::query()->create([
        'slug' => 'abaya-waterfall-regular',
        'name' => ['id' => 'Abaya Waterfall', 'en' => 'Waterfall Abaya'],
    ]);
    $regularVariant = ProductVariant::query()->create([
        'product_id' => $regularProduct->id,
        'sku' => 'WF-REG-01',
        'name' => ['id' => 'M', 'en' => 'M'],
        'price' => 500000,
        'stock_on_hand' => 20,
    ]);

    $saleProduct = Product::query()->create([
        'slug' => 'khimar-waterfall-sale',
        'name' => ['id' => 'Khimar Sale', 'en' => 'Sale Khimar'],
    ]);
    $saleVariant = ProductVariant::query()->create([
        'product_id' => $saleProduct->id,
        'sku' => 'WF-SALE-01',
        'name' => ['id' => 'All Size', 'en' => 'All Size'],
        'price' => 200000,
        'compare_at_price' => 300000,
        'stock_on_hand' => 20,
    ]);

    $cartService = app(CartService::class);

    // 1. Order coupon rejected when stackable auto product promo drops subtotalAfterProduct below min_order_amount
    $stackableProductPromo = Promotion::query()->create([
        'code' => null,
        'name' => 'Auto Produk Stackable 150rb',
        'type' => PromotionType::SpecificProductsFixedItem,
        'discount_value' => 150000,
        'target_product_ids' => [$regularProduct->id],
        'combine_with_order_discounts' => true,
        'combine_with_shipping_discounts' => true,
        'is_active' => true,
    ]);

    $orderCoupon = Promotion::query()->create([
        'code' => 'ORDER400',
        'name' => 'Kupon Order Min 400rb',
        'type' => PromotionType::FixedOrder,
        'discount_value' => 50000,
        'min_order_amount' => 400000,
        'combine_with_product_discounts' => true,
        'combine_with_shipping_discounts' => true,
        'is_active' => true,
    ]);

    $cart1 = $cartService->resolve(null, 'wf-order-reject');
    $cartService->addItem($cart1, $regularVariant, 1); // subtotal 500,000 -> after auto product 350,000 < 400,000

    expect(fn () => $cartService->applyCoupon($cart1->refresh(), 'ORDER400'))
        ->toThrow(DomainException::class, 'Minimum belanja setelah diskon produk untuk kupon ini adalah Rp 400.000.');
    expect($cart1->refresh()->coupon_code)->toBeNull();

    // 2. Order coupon accepted when auto product promo is exclusive (combine_with_order_discounts = false)
    $stackableProductPromo->update(['combine_with_order_discounts' => false]);

    $appliedOrder = $cartService->applyCoupon($cart1->refresh(), 'ORDER400');
    expect($appliedOrder->code)->toBe('ORDER400')
        ->and($cart1->refresh()->coupon_code)->toBe('ORDER400')
        ->and($cartService->summarize($cart1->refresh())['order_discount'])->toBe(50000);

    // 3. Shipping coupon accepted when shipping_cost === 0 and subtotalAfterProduct >= min_order_amount,
    //    and rejected when stackable auto product promo drops subtotalAfterProduct < min_order_amount
    $stackableProductPromo->update(['combine_with_order_discounts' => true]);

    $shippingCouponOk = Promotion::query()->create([
        'code' => 'FREESHIP300',
        'name' => 'Gratis Ongkir Min 300rb',
        'type' => PromotionType::ShippingDiscount,
        'discount_value' => 20000,
        'min_order_amount' => 300000,
        'combine_with_product_discounts' => true,
        'is_active' => true,
    ]);

    $shippingCouponFail = Promotion::query()->create([
        'code' => 'FREESHIP400',
        'name' => 'Gratis Ongkir Min 400rb',
        'type' => PromotionType::ShippingDiscount,
        'discount_value' => 20000,
        'min_order_amount' => 400000,
        'combine_with_product_discounts' => true,
        'is_active' => true,
    ]);

    $cart2 = $cartService->resolve(null, 'wf-ship-check');
    $cartService->addItem($cart2, $regularVariant, 1); // shipping_cost === 0, subtotalAfterProduct = 350,000

    $appliedShip = $cartService->applyCoupon($cart2->refresh(), 'FREESHIP300');
    expect($appliedShip->code)->toBe($shippingCouponOk->code)
        ->and($cart2->refresh()->coupon_code)->toBe('FREESHIP300');

    expect(fn () => $cartService->applyCoupon($cart2->refresh(), 'FREESHIP400'))
        ->toThrow(DomainException::class, 'Minimum belanja setelah diskon produk untuk kupon ini adalah Rp 400.000.');
    // Rejected coupon must not overwrite existing coupon_code in DB
    expect($cart2->refresh()->coupon_code)->toBe('FREESHIP300');

    // 4. Order coupon with exclude_sale_items = true rejected when non-sale net subtotal after auto product discount < min_order_amount
    $orderCoupon->update(['is_active' => false]);
    $shippingCouponOk->update(['is_active' => false]);
    $shippingCouponFail->update(['is_active' => false]);

    Promotion::query()->create([
        'code' => 'NOSALEMIN400',
        'name' => 'Kupon Non-Sale Min 400rb',
        'type' => PromotionType::FixedOrder,
        'discount_value' => 40000,
        'min_order_amount' => 400000,
        'exclude_sale_items' => true,
        'combine_with_product_discounts' => true,
        'is_active' => true,
    ]);

    $cart3 = $cartService->resolve(null, 'wf-exclude-sale');
    $cartService->addItem($cart3, $regularVariant, 1); // 500,000 - 150,000 auto product = 350,000 non-sale net
    $cartService->addItem($cart3, $saleVariant, 1);    // 200,000 sale item (total subtotal = 700,000, subtotalAfterProduct = 550,000)

    expect(fn () => $cartService->applyCoupon($cart3->refresh(), 'NOSALEMIN400'))
        ->toThrow(DomainException::class, 'Minimum belanja setelah diskon produk untuk kupon ini adalah Rp 400.000.');
    expect($cart3->refresh()->coupon_code)->toBeNull();
});

test('target_variant_ids discounts only targeted variants without affecting sibling variants', function (): void {
    Mail::fake();

    $product = Product::query()->create([
        'slug' => 'gamis-variant-target',
        'name' => ['id' => 'Gamis Target Varian', 'en' => 'Variant Target Gamis'],
    ]);
    $targetVariant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'VT-TARGET-M',
        'name' => ['id' => 'Maroon / M', 'en' => 'Maroon / M'],
        'price' => 400000,
        'stock_on_hand' => 10,
    ]);
    $siblingVariant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'VT-SIBLING-L',
        'name' => ['id' => 'Hitam / L', 'en' => 'Black / L'],
        'price' => 400000,
        'stock_on_hand' => 10,
    ]);

    $cartService = app(CartService::class);
    $checkout = app(CheckoutService::class);
    $promoService = app(PromotionService::class);

    // 1. Automatic SpecificProductsFixedItem targeting only $targetVariant
    $autoFixed = Promotion::query()->create([
        'code' => null,
        'name' => 'Clearance Maroon 50rb',
        'type' => PromotionType::SpecificProductsFixedItem,
        'discount_value' => 50000,
        'target_variant_ids' => [$targetVariant->id],
        'is_active' => true,
    ]);

    $targetPricing = $promoService->resolveVariantPricing($targetVariant, $product);
    $siblingPricing = $promoService->resolveVariantPricing($siblingVariant, $product);

    expect($targetPricing['price'])->toBe(350000)
        ->and($targetPricing['has_discount'])->toBeTrue()
        ->and($siblingPricing['price'])->toBe(400000)
        ->and($siblingPricing['has_discount'])->toBeFalse();

    $cart = $cartService->resolve(null, 'variant-target-auto');
    $targetItem = $cartService->addItem($cart, $targetVariant, 2); // 800,000 -> -100,000
    $siblingItem = $cartService->addItem($cart, $siblingVariant, 1); // 400,000 -> 0

    $summary = $cartService->summarize($cart->refresh());
    expect($summary['product_discount'])->toBe(100000)
        ->and($summary['item_discounts'][$targetItem->id])->toBe(100000)
        ->and($summary['item_discounts'][$siblingItem->id] ?? 0)->toBe(0)
        ->and($summary['grand_total'])->toBe(1100000);

    $order = $checkout->placeOrder($cart->refresh(), [
        'customer_email' => 'vt-auto@example.com',
        'customer_name' => 'Variant Target Buyer',
        'shipping_address' => ['street_line1' => 'Jl. Varian', 'city' => 'Jakarta'],
        'session_id' => 'variant-target-auto',
    ]);
    expect($order->discount_total)->toBe(100000)
        ->and($order->grand_total)->toBe(1100000);

    // 2. Coupon SpecificProductsPercentage targeting only $targetVariant rejects cart with only $siblingVariant
    $autoFixed->update(['is_active' => false]);

    Promotion::query()->create([
        'code' => 'MAROON25',
        'name' => 'Kupon Maroon 25%',
        'type' => PromotionType::SpecificProductsPercentage,
        'discount_value' => 25,
        'target_variant_ids' => [$targetVariant->id],
        'is_active' => true,
    ]);

    $siblingCart = $cartService->resolve(null, 'variant-target-sibling-only');
    $cartService->addItem($siblingCart, $siblingVariant, 1);

    expect(fn () => $cartService->applyCoupon($siblingCart->refresh(), 'MAROON25'))
        ->toThrow(DomainException::class, 'Tidak ada produk di keranjang yang memenuhi syarat promo ini.');

    $cartService->addItem($siblingCart->refresh(), $targetVariant, 1);
    $cartService->applyCoupon($siblingCart->refresh(), 'MAROON25');
    $couponSummary = $cartService->summarize($siblingCart->refresh());

    // 25% of 400,000 ($targetVariant only) = 100,000; grand total = 800,000 - 100,000 = 700,000
    expect($couponSummary['discount_total'])->toBe(100000)
        ->and($couponSummary['grand_total'])->toBe(700000);
});

test('multi-coupon stacking across buckets works end-to-end with bucket/combine guards and per-code removal', function (): void {
    Mail::fake();

    $product = Product::query()->create([
        'slug' => 'abaya-multi-coupon',
        'name' => ['id' => 'Abaya Multi Kupon', 'en' => 'Multi Coupon Abaya'],
    ]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'MC-001',
        'name' => ['id' => 'M', 'en' => 'M'],
        'price' => 500000,
        'stock_on_hand' => 20,
    ]);

    $orderCoupon1 = Promotion::query()->create([
        'code' => 'ORD50',
        'name' => 'Potongan Order 50rb',
        'type' => PromotionType::FixedOrder,
        'discount_value' => 50000,
        'combine_with_product_discounts' => false,
        'combine_with_order_discounts' => false,
        'combine_with_shipping_discounts' => true,
        'is_active' => true,
    ]);

    Promotion::query()->create([
        'code' => 'ORD20',
        'name' => 'Potongan Order 20rb',
        'type' => PromotionType::FixedOrder,
        'discount_value' => 20000,
        'combine_with_shipping_discounts' => true,
        'is_active' => true,
    ]);

    $shipCoupon = Promotion::query()->create([
        'code' => 'SHIP15',
        'name' => 'Potongan Ongkir 15rb',
        'type' => PromotionType::ShippingDiscount,
        'discount_value' => 15000,
        'combine_with_product_discounts' => true,
        'combine_with_order_discounts' => true,
        'is_active' => true,
    ]);

    Promotion::query()->create([
        'code' => 'SHIPNOSTACK',
        'name' => 'Ongkir Eksklusif',
        'type' => PromotionType::ShippingDiscount,
        'discount_value' => 20000,
        'combine_with_product_discounts' => false,
        'combine_with_order_discounts' => false,
        'is_active' => true,
    ]);

    $cartService = app(CartService::class);
    $checkout = app(CheckoutService::class);
    $cancelAction = app(CancelOrderAction::class);

    $cart = $cartService->resolve(null, 'multi-coupon-session');
    $cartService->addItem($cart, $variant, 1);
    $cartService->setShipping($cart, '8499', 'jne', 'REG', 25000, '2-3 days');

    // Apply order coupon + compatible shipping coupon
    $cartService->applyCoupon($cart->refresh(), 'ORD50');
    $cartService->applyCoupon($cart->refresh(), 'SHIP15');

    expect($cart->refresh()->normalizedCouponCodes())->toBe(['ORD50', 'SHIP15'])
        ->and($cart->coupon_code)->toBe('ORD50');

    // Same bucket (order + order) rejected
    expect(fn () => $cartService->applyCoupon($cart->refresh(), 'ORD20'))
        ->toThrow(DomainException::class, 'Sudah ada kupon untuk kategori yang sama. Hapus kupon sebelumnya terlebih dahulu.');

    // Both coupons apply in summarize()
    $summary = $cartService->summarize($cart->refresh());
    expect($summary['order_discount'])->toBe(50000)
        ->and($summary['shipping_discount'])->toBe(15000)
        ->and($summary['discount_total'])->toBe(65000)
        ->and($summary['grand_total'])->toBe(460000)
        ->and($summary['applied_promotions'])->toHaveCount(2);

    // Non-combinable cross-bucket coupon rejected
    $cartIncompatible = $cartService->resolve(null, 'multi-coupon-incompatible');
    $cartService->addItem($cartIncompatible, $variant, 1);
    $cartService->applyCoupon($cartIncompatible->refresh(), 'ORD50');
    expect(fn () => $cartService->applyCoupon($cartIncompatible->refresh(), 'SHIPNOSTACK'))
        ->toThrow(DomainException::class, 'Kode kupon ini tidak dapat digabung dengan kupon yang sudah aktif di keranjang.');

    // Remove single coupon keeps the other
    $cartService->removeCoupon($cart->refresh(), 'ORD50');
    expect($cart->refresh()->normalizedCouponCodes())->toBe(['SHIP15'])
        ->and($cart->coupon_code)->toBe('SHIP15');

    // Re-apply ORD50 and checkout -> both persisted in order_promotions & cart reset
    $cartService->applyCoupon($cart->refresh(), 'ORD50');
    $order = $checkout->placeOrder($cart->refresh(), [
        'customer_email' => 'multi@example.com',
        'customer_name' => 'Multi Coupon Buyer',
        'shipping_address' => ['street_line1' => 'Jl. Multi', 'city' => 'Bandung'],
        'session_id' => 'multi-coupon-session',
    ]);

    expect($order->discount_total)->toBe(65000)
        ->and($order->appliedPromotions)->toHaveCount(2)
        ->and($orderCoupon1->refresh()->usage_count)->toBe(1)
        ->and($shipCoupon->refresh()->usage_count)->toBe(1)
        ->and($cart->refresh()->coupon_code)->toBeNull()
        ->and($cart->coupon_codes)->toBeNull();

    // Cancel restores both quotas
    $cancelAction->execute($order, reason: 'Cancel multi coupon', byAdmin: true);
    expect($orderCoupon1->refresh()->usage_count)->toBe(0)
        ->and($shipCoupon->refresh()->usage_count)->toBe(0);

    // HTTP endpoints: POST twice, DELETE specific code, DELETE all
    $this->post('/api/cart/items', ['variant_id' => $variant->id, 'quantity' => 1])->assertRedirect();
    $this->post('/api/cart/coupon', ['coupon_code' => 'ORD50'])->assertRedirect();
    $this->post('/api/cart/coupon', ['coupon_code' => 'SHIP15'])->assertRedirect();

    $this->get('/id/cart')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('cart.coupon_codes', ['ORD50', 'SHIP15']));

    $this->delete('/api/cart/coupon', ['coupon_code' => 'ORD50'])->assertRedirect();
    $this->get('/id/cart')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('cart.coupon_codes', ['SHIP15']));

    $this->delete('/api/cart/coupon')->assertRedirect();
    $this->get('/id/cart')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('cart.coupon_codes', []));
});

test('multiple non-overlapping automatic product promos apply together per item with anti double-discount and controlled cross-bucket stacking', function (): void {
    Mail::fake();

    $huma = Product::query()->create([
        'slug' => 'huma-year-end',
        'name' => ['id' => 'Huma Dress', 'en' => 'Huma Dress'],
    ]);
    $humaVariant = ProductVariant::query()->create([
        'product_id' => $huma->id,
        'sku' => 'HUMA-YE-1',
        'name' => ['id' => 'Black / M', 'en' => 'Black / M'],
        'price' => 899000,
        'stock_on_hand' => 20,
    ]);

    $sideKhimar = Product::query()->create([
        'slug' => 'side-khimar-year-end',
        'name' => ['id' => 'Side Khimar', 'en' => 'Side Khimar'],
    ]);
    $sideKhimarVariant = ProductVariant::query()->create([
        'product_id' => $sideKhimar->id,
        'sku' => 'SK-YE-1',
        'name' => ['id' => 'Ivory', 'en' => 'Ivory'],
        'price' => 349000,
        'stock_on_hand' => 20,
    ]);

    $promoHuma = Promotion::query()->create([
        'code' => null,
        'name' => 'END YEAR 399K',
        'type' => PromotionType::SpecificProductsFixedItem,
        'discount_value' => 399000,
        'target_product_ids' => [$huma->id],
        'combine_with_order_discounts' => false,
        'combine_with_shipping_discounts' => true,
        'is_active' => true,
    ]);

    $promoSideKhimar = Promotion::query()->create([
        'code' => null,
        'name' => 'END YEAR 99K',
        'type' => PromotionType::SpecificProductsFixedItem,
        'discount_value' => 99000,
        'target_product_ids' => [$sideKhimar->id],
        'combine_with_order_discounts' => false,
        'combine_with_shipping_discounts' => true,
        'is_active' => true,
    ]);

    // Overlapping weaker promo on Huma (must NOT double-discount Huma)
    $promoHumaWeaker = Promotion::query()->create([
        'code' => null,
        'name' => 'PROMO HUMA 200K',
        'type' => PromotionType::SpecificProductsFixedItem,
        'discount_value' => 200000,
        'target_product_ids' => [$huma->id],
        'combine_with_order_discounts' => false,
        'combine_with_shipping_discounts' => true,
        'is_active' => true,
    ]);

    $cartService = app(CartService::class);
    $checkout = app(CheckoutService::class);
    $cancelAction = app(CancelOrderAction::class);

    $cart = $cartService->resolve(null, 'year-end-multi-product');
    $humaItem = $cartService->addItem($cart, $humaVariant, 1);           // 899,000 - 399,000 = 500,000
    $sideKhimarItem = $cartService->addItem($cart, $sideKhimarVariant, 1); // 349,000 - 99,000  = 250,000

    $summary = $cartService->summarize($cart->refresh());
    $appliedIds = collect($summary['applied_promotions'])->map(fn (array $e): int => $e['promotion']->id)->all();

    expect($summary['product_discount'])->toBe(498000)
        ->and($summary['grand_total'])->toBe(750000)
        ->and($summary['item_discounts'][$humaItem->id])->toBe(399000)
        ->and($summary['item_discounts'][$sideKhimarItem->id])->toBe(99000)
        ->and($appliedIds)->toHaveCount(2)
        ->and($appliedIds)->toContain($promoHuma->id, $promoSideKhimar->id)
        ->and($appliedIds)->not->toContain($promoHumaWeaker->id);

    // Free shipping stacks with both product promos when mutually allowed
    $freeShipping = Promotion::query()->create([
        'code' => null,
        'name' => 'Gratis Ongkir Year End',
        'type' => PromotionType::ShippingDiscount,
        'discount_value' => 25000,
        'combine_with_product_discounts' => true,
        'combine_with_order_discounts' => true,
        'is_active' => true,
    ]);

    // Order promo that is stackable with neither product promo (250k < 498k -> product promos win!)
    Promotion::query()->create([
        'code' => null,
        'name' => 'Auto Order 250k',
        'type' => PromotionType::FixedOrder,
        'discount_value' => 250000,
        'combine_with_product_discounts' => false,
        'combine_with_shipping_discounts' => true,
        'is_active' => true,
    ]);

    $cartService->setShipping($cart->refresh(), '8499', 'jne', 'REG', 25000, '2-3 days');
    $stackedSummary = $cartService->summarize($cart->refresh());
    expect($stackedSummary['product_discount'])->toBe(498000)
        ->and($stackedSummary['order_discount'])->toBe(0)
        ->and($stackedSummary['shipping_discount'])->toBe(25000)
        ->and($stackedSummary['discount_total'])->toBe(523000)
        ->and($stackedSummary['grand_total'])->toBe(750000)
        ->and($stackedSummary['applied_promotions'])->toHaveCount(3);

    $order = $checkout->placeOrder($cart->refresh(), [
        'customer_email' => 'yearend@example.com',
        'customer_name' => 'Year End Buyer',
        'shipping_address' => ['street_line1' => 'Jl. Year End', 'city' => 'Jakarta'],
        'session_id' => 'year-end-multi-product',
    ]);

    expect($order->discount_total)->toBe(523000)
        ->and($order->grand_total)->toBe(750000)
        ->and($order->appliedPromotions)->toHaveCount(3)
        ->and($promoHuma->refresh()->usage_count)->toBe(1)
        ->and($promoSideKhimar->refresh()->usage_count)->toBe(1)
        ->and($promoHumaWeaker->refresh()->usage_count)->toBe(0)
        ->and($freeShipping->refresh()->usage_count)->toBe(1);

    // Cancelling restores all 3 applied promos
    $cancelAction->execute($order, reason: 'Cancel year end test', byAdmin: true);
    expect($promoHuma->refresh()->usage_count)->toBe(0)
        ->and($promoSideKhimar->refresh()->usage_count)->toBe(0)
        ->and($freeShipping->refresh()->usage_count)->toBe(0);
});

test('SpecificProductsFixedPrice sets exact target selling price across different product prices, skips cheaper items, and combines across promos', function (): void {
    Mail::fake();

    $safa = Product::query()->create(['slug' => 'safa-fp', 'name' => ['id' => 'Safa', 'en' => 'Safa']]);
    $safaVariant = ProductVariant::query()->create(['product_id' => $safa->id, 'sku' => 'FP-SAFA', 'name' => ['id' => 'M', 'en' => 'M'], 'price' => 699000, 'stock_on_hand' => 10]);

    $hayya = Product::query()->create(['slug' => 'hayya-fp', 'name' => ['id' => 'Hayya', 'en' => 'Hayya']]);
    $hayyaVariant = ProductVariant::query()->create(['product_id' => $hayya->id, 'sku' => 'FP-HAYYA', 'name' => ['id' => 'M', 'en' => 'M'], 'price' => 749000, 'stock_on_hand' => 10]);

    $hara = Product::query()->create(['slug' => 'hara-fp', 'name' => ['id' => 'Hara', 'en' => 'Hara']]);
    $haraVariant = ProductVariant::query()->create(['product_id' => $hara->id, 'sku' => 'FP-HARA', 'name' => ['id' => 'M', 'en' => 'M'], 'price' => 649000, 'stock_on_hand' => 10]);

    $cheap = Product::query()->create(['slug' => 'cheap-fp', 'name' => ['id' => 'Inner Cheap', 'en' => 'Cheap Inner']]);
    $cheapVariant = ProductVariant::query()->create(['product_id' => $cheap->id, 'sku' => 'FP-CHEAP', 'name' => ['id' => 'All', 'en' => 'All'], 'price' => 300000, 'stock_on_hand' => 10]);

    $huma = Product::query()->create(['slug' => 'huma-fp', 'name' => ['id' => 'Huma', 'en' => 'Huma']]);
    $humaVariant = ProductVariant::query()->create(['product_id' => $huma->id, 'sku' => 'FP-HUMA', 'name' => ['id' => 'M', 'en' => 'M'], 'price' => 899000, 'stock_on_hand' => 10]);

    $sideKhimar = Product::query()->create(['slug' => 'side-khimar-fp', 'name' => ['id' => 'Side Khimar', 'en' => 'Side Khimar']]);
    $sideKhimarVariant = ProductVariant::query()->create(['product_id' => $sideKhimar->id, 'sku' => 'FP-SK', 'name' => ['id' => 'All', 'en' => 'All'], 'price' => 349000, 'stock_on_hand' => 10]);

    $promo450 = Promotion::query()->create([
        'code' => null,
        'name' => 'Year End 450K',
        'type' => PromotionType::SpecificProductsFixedPrice,
        'discount_value' => 450000,
        'target_product_ids' => [$safa->id, $hayya->id, $hara->id, $cheap->id],
        'is_active' => true,
    ]);

    expect($promo450->formattedValue())->toBe('Jadi Rp 450.000');

    $cartService = app(CartService::class);
    $checkout = app(CheckoutService::class);

    // 1. Single fixed-price promo across Safa (699k), Hayya (749k), Hara (649k) -> each becomes 450k (grand_total = 1,350,000)
    $cart = $cartService->resolve(null, 'fp-single-promo');
    $safaItem = $cartService->addItem($cart, $safaVariant, 1);
    $hayyaItem = $cartService->addItem($cart, $hayyaVariant, 1);
    $haraItem = $cartService->addItem($cart, $haraVariant, 1);

    $summary = $cartService->summarize($cart->refresh());
    expect($summary['item_discounts'][$safaItem->id])->toBe(249000)
        ->and($summary['item_discounts'][$hayyaItem->id])->toBe(299000)
        ->and($summary['item_discounts'][$haraItem->id])->toBe(199000)
        ->and($summary['product_discount'])->toBe(747000)
        ->and($summary['grand_total'])->toBe(1350000);

    // 2. Cheaper item (300k < 450k) gets 0 discount and price does not increase
    $cheapCart = $cartService->resolve(null, 'fp-cheaper-item');
    $cheapItem = $cartService->addItem($cheapCart, $cheapVariant, 1);
    $cheapSummary = $cartService->summarize($cheapCart->refresh());
    expect($cheapSummary['product_discount'])->toBe(0)
        ->and($cheapSummary['item_discounts'][$cheapItem->id] ?? 0)->toBe(0)
        ->and($cheapSummary['grand_total'])->toBe(300000);

    // 3. Cross-promo combination: Year End 450K (Safa) + Year End 500K (Huma) + Year End 250K (Side Khimar) -> grand_total = 1,200,000
    Promotion::query()->create([
        'code' => null,
        'name' => 'Year End 500K',
        'type' => PromotionType::SpecificProductsFixedPrice,
        'discount_value' => 500000,
        'target_product_ids' => [$huma->id],
        'is_active' => true,
    ]);
    Promotion::query()->create([
        'code' => null,
        'name' => 'Year End 250K',
        'type' => PromotionType::SpecificProductsFixedPrice,
        'discount_value' => 250000,
        'target_product_ids' => [$sideKhimar->id],
        'is_active' => true,
    ]);

    $comboCart = $cartService->resolve(null, 'fp-combo-promo');
    $cartService->addItem($comboCart, $safaVariant, 1);       // 699k -> 450k
    $cartService->addItem($comboCart, $humaVariant, 1);       // 899k -> 500k
    $cartService->addItem($comboCart, $sideKhimarVariant, 1); // 349k -> 250k

    $comboSummary = $cartService->summarize($comboCart->refresh());
    expect($comboSummary['grand_total'])->toBe(1200000)
        ->and($comboSummary['applied_promotions'])->toHaveCount(3);

    $order = $checkout->placeOrder($comboCart->refresh(), [
        'customer_email' => 'fixedprice@example.com',
        'customer_name' => 'Fixed Price Buyer',
        'shipping_address' => ['street_line1' => 'Jl. Fixed', 'city' => 'Jakarta'],
        'session_id' => 'fp-combo-promo',
    ]);
    expect($order->grand_total)->toBe(1200000)
        ->and($order->appliedPromotions)->toHaveCount(3);
});
