<?php

namespace App\Services;

use App\Enums\OrderState;
use App\Enums\UserRole;
use App\Events\OrderPlaced;
use App\Models\Cart;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\MediaHelper;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class CheckoutService
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly OrderCodeService $orderCodeService,
        private readonly InventoryService $inventoryService,
        private readonly PromotionService $promotionService,
        private readonly OrderTransitionService $orderTransitionService,
        private readonly TaxService $taxService,
        private readonly RajaOngkirService $rajaOngkirService,
    ) {}

    private function normalizeShippingCost(Cart $cart): void
    {
        if (
            $cart->shipping_courier === null
            || trim((string) $cart->shipping_courier) === ''
            || $cart->shipping_service === null
            || trim((string) $cart->shipping_service) === ''
        ) {
            return;
        }

        $destination = (int) $cart->rajaongkir_destination_id;
        if ($destination <= 0) {
            throw new DomainException('Kota tujuan pengiriman tidak valid. Silakan pilih ulang alamat pengiriman.');
        }

        $apiKey = trim((string) config('services.rajaongkir.api_key', ''));
        if ($apiKey === '') {
            if (! app()->environment('testing')) {
                throw new DomainException('Layanan ongkir belum dikonfigurasi. Silakan hubungi admin toko.');
            }

            return;
        }

        $option = $this->rajaOngkirService->resolveShippingOption(
            destination: $destination,
            weightGrams: $this->rajaOngkirService->calculateCartWeight($cart),
            courier: (string) $cart->shipping_courier,
            service: (string) $cart->shipping_service,
        );

        if ($option === null) {
            throw new DomainException('Opsi pengiriman tidak valid atau tarif sudah berubah. Silakan pilih ulang ongkir.');
        }

        $cart->update([
            'shipping_cost' => (int) $option['cost'],
            'shipping_etd' => $option['etd'] !== '' ? $option['etd'] : null,
        ]);
    }

    /**
     * Place a bank-transfer order from the active cart.
     * Atomically verifies & decrements stock, auto-creates guest accounts with activation token,
     * snapshots line items, clears cart, and dispatches OrderPlaced.
     *
     * @param  array{
     *     customer_email: string,
     *     customer_name: string,
     *     customer_phone?: string|null,
     *     shipping_address: array<string, mixed>,
     *     locale?: string,
     *     notes?: string|null,
     *     session_id?: string|null,
     *     idempotency_key?: string|null
     * }  $input
     */
    public function placeOrder(Cart $cart, array $input, ?User $authenticatedUser = null): Order
    {
        $customerEmail = strtolower(trim($input['customer_email']));
        $locale = $input['locale'] ?? 'id';
        $idempotencyKey = isset($input['idempotency_key']) && trim((string) $input['idempotency_key']) !== ''
            ? trim((string) $input['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existingOrder = Order::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existingOrder !== null) {
                return $existingOrder->load('items', 'appliedPromotions');
            }
        }

        $this->normalizeShippingCost($cart);

        try {
            $result = DB::transaction(function () use ($cart, $input, $authenticatedUser, $customerEmail, $locale, $idempotencyKey): array {
                /** @var Cart $lockedCart */
                $lockedCart = Cart::query()->whereKey($cart->id)->lockForUpdate()->firstOrFail();
                $lockedCart->load('items.variant.product.featuredAsset', 'items.variant.featuredAsset');

                if ($lockedCart->items->isEmpty()) {
                    throw new DomainException('Keranjang sudah diproses atau kosong.');
                }

                if ($idempotencyKey !== null) {
                    $existingOrder = Order::query()->where('idempotency_key', $idempotencyKey)->first();
                    if ($existingOrder !== null) {
                        return [
                            'order' => $existingOrder->load('items', 'appliedPromotions'),
                            'activation_token' => null,
                            'already_placed' => true,
                        ];
                    }
                }

                $cart = $lockedCart;

                $variantIds = $cart->items->pluck('product_variant_id')->all();

                /** @var Collection<int, ProductVariant> $lockedVariants */
                $lockedVariants = ProductVariant::query()
                    ->whereIn('id', $variantIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $cart->load('items.variant.product.featuredAsset', 'items.variant.featuredAsset');

                $summary = $this->cartService->summarize($cart, $customerEmail, $authenticatedUser?->id);

                foreach ($cart->items as $item) {
                    $variant = $lockedVariants->get($item->product_variant_id);
                    if ($variant === null || ! $variant->is_enabled) {
                        throw new DomainException('One of the items in your cart is no longer available.');
                    }

                    if (! $variant->hasStockFor($item->quantity)) {
                        throw new DomainException("Insufficient stock for {$variant->sku}.");
                    }
                }

                // Resolve or auto-create customer user for guest checkout account activation
                $activationToken = null;
                $customerUser = $authenticatedUser;

                if ($customerUser === null) {
                    $existingUser = User::query()->where('email', $customerEmail)->first();

                    if ($existingUser === null) {
                        $customerUser = User::query()->create([
                            'name' => $input['customer_name'],
                            'first_name' => $input['customer_name'],
                            'role' => UserRole::Customer,
                            'email' => $customerEmail,
                            'phone' => $input['customer_phone'] ?? null,
                            'locale' => $locale,
                            'password' => Str::password(32),
                            'has_password' => false,
                        ]);
                        $activationToken = Password::broker()->createToken($customerUser);
                    } elseif (! $existingUser->has_password) {
                        $customerUser = $existingUser;
                        $activationToken = Password::broker()->createToken($existingUser);
                    } else {
                        $customerUser = null;
                    }
                }

                // Atomically lock and re-validate all stacked promotions & per-customer limits inside the transaction
                $hasExplicitCoupon = $cart->coupon_code !== null && trim($cart->coupon_code) !== '';
                $lockedExplicitCoupon = null;

                if ($hasExplicitCoupon) {
                    $lockedExplicitCoupon = Promotion::query()
                        ->whereRaw('UPPER(code) = ?', [strtoupper(trim((string) $cart->coupon_code))])
                        ->lockForUpdate()
                        ->first();

                    if ($lockedExplicitCoupon === null || ! $lockedExplicitCoupon->isCurrentlyValid()) {
                        throw new DomainException('Kode kupon sudah tidak berlaku atau kuota pemakaian telah habis.');
                    }

                    if ($lockedExplicitCoupon->hasCustomerReachedLimit($customerEmail, $customerUser?->id)) {
                        throw new DomainException('Anda sudah mencapai batas pemakaian untuk kode kupon ini.');
                    }

                    if ($summary['subtotal'] < $lockedExplicitCoupon->min_order_amount) {
                        throw new DomainException('Minimum belanja untuk kode kupon belum terpenuhi.');
                    }
                }

                $candidatePromoIds = collect($summary['applied_promotions'])
                    ->map(static fn (array $entry): int => $entry['promotion']->id)
                    ->when($lockedExplicitCoupon !== null, static fn ($ids) => $ids->push($lockedExplicitCoupon->id))
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                /** @var Collection<int, Promotion> $lockedPromotions */
                $lockedPromotions = $candidatePromoIds !== []
                    ? Promotion::query()
                        ->whereIn('id', $candidatePromoIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id')
                    : new Collection;

                $lockedProductPromo = null;
                $lockedOrderPromo = null;
                $lockedShippingPromo = null;

                if ($lockedExplicitCoupon !== null) {
                    $couponFresh = $lockedPromotions->get($lockedExplicitCoupon->id) ?? $lockedExplicitCoupon;
                    match ($couponFresh->type->bucket()) {
                        'product' => $lockedProductPromo = $couponFresh,
                        'shipping' => $lockedShippingPromo = $couponFresh,
                        default => $lockedOrderPromo = $couponFresh,
                    };
                }

                foreach ($summary['applied_promotions'] as $entry) {
                    $lockedPromo = $lockedPromotions->get($entry['promotion']->id);
                    if (
                        $lockedPromo === null
                        || ! $lockedPromo->isCurrentlyValid()
                        || $lockedPromo->hasCustomerReachedLimit($customerEmail, $customerUser?->id)
                    ) {
                        continue;
                    }

                    $bucket = $lockedPromo->type->bucket();
                    if ($bucket === 'product' && $lockedProductPromo === null) {
                        if (
                            ($lockedOrderPromo === null || $lockedPromo->canCombineWith($lockedOrderPromo))
                            && ($lockedShippingPromo === null || $lockedPromo->canCombineWith($lockedShippingPromo))
                        ) {
                            $lockedProductPromo = $lockedPromo;
                        }
                    } elseif ($bucket === 'order' && $lockedOrderPromo === null) {
                        if (
                            ($lockedProductPromo === null || $lockedPromo->canCombineWith($lockedProductPromo))
                            && ($lockedShippingPromo === null || $lockedPromo->canCombineWith($lockedShippingPromo))
                        ) {
                            $lockedOrderPromo = $lockedPromo;
                        }
                    } elseif ($bucket === 'shipping' && $lockedShippingPromo === null) {
                        if (
                            ($lockedProductPromo === null || $lockedPromo->canCombineWith($lockedProductPromo))
                            && ($lockedOrderPromo === null || $lockedPromo->canCombineWith($lockedOrderPromo))
                        ) {
                            $lockedShippingPromo = $lockedPromo;
                        }
                    }
                }

                $finalPromoEval = $this->promotionService->evaluateStackedPromotions(
                    productPromo: $lockedProductPromo,
                    orderPromo: $lockedOrderPromo,
                    shippingPromo: $lockedShippingPromo,
                    cart: $cart,
                    subtotal: $summary['subtotal'],
                    shippingCost: $summary['shipping_total'],
                );

                $appliedEntries = array_values(array_filter(
                    $finalPromoEval['applied_promotions'],
                    static fn (array $entry): bool => $entry['discount_amount'] > 0
                        || ($lockedExplicitCoupon !== null && $entry['promotion']->id === $lockedExplicitCoupon->id),
                ));

                $appliedPromotion = $lockedExplicitCoupon ?? $finalPromoEval['promotion'];
                $discountTotal = $finalPromoEval['discount_total'];
                $itemDiscounts = $finalPromoEval['item_discounts'];

                $tax = $this->taxService->calculate(
                    subtotal: $summary['subtotal'],
                    productDiscount: $finalPromoEval['product_discount'],
                    orderDiscount: $finalPromoEval['order_discount'],
                    shippingTotal: $summary['shipping_total'],
                    shippingDiscount: $finalPromoEval['shipping_discount'],
                );

                $grandTotal = $tax['grand_total'];
                $placedAt = now();
                $expiryHours = max(1, SiteSetting::current()->payment_expiry_hours ?: 24);
                $paymentExpiresAt = $placedAt->copy()->addHours($expiryHours);

                $order = Order::query()->create([
                    'code' => $this->orderCodeService->generate(),
                    'user_id' => $customerUser?->id,
                    'session_id' => $input['session_id'] ?? $cart->session_id,
                    'customer_email' => $customerEmail,
                    'customer_name' => $input['customer_name'],
                    'customer_phone' => $input['customer_phone'] ?? null,
                    'state' => OrderState::AwaitingPayment,
                    'shipping_address' => $input['shipping_address'],
                    'shipping_courier' => $cart->shipping_courier,
                    'shipping_service' => $cart->shipping_service,
                    'shipping_etd' => $cart->shipping_etd,
                    'subtotal' => $summary['subtotal'],
                    'discount_total' => $discountTotal,
                    'shipping_total' => $summary['shipping_total'],
                    'tax_enabled' => $tax['enabled'],
                    'tax_name' => $tax['enabled'] ? $tax['name'] : null,
                    'tax_rate' => $tax['rate'],
                    'tax_inclusive' => $tax['inclusive'],
                    'tax_on_shipping' => $tax['tax_on_shipping'],
                    'taxable_amount' => $tax['taxable_amount'],
                    'tax_total' => $tax['tax_total'],
                    'grand_total' => $grandTotal,
                    'coupon_code' => $appliedPromotion?->code,
                    'promotion_id' => $appliedPromotion?->id,
                    'payment_method' => 'bank_transfer',
                    'payment_receipt_disk' => MediaHelper::receiptDisk(),
                    'placed_at' => $placedAt,
                    'payment_expires_at' => $paymentExpiresAt,
                    'locale' => $locale,
                    'notes' => $input['notes'] ?? null,
                    'idempotency_key' => $idempotencyKey,
                ]);

                $this->orderTransitionService->recordHistory(
                    order: $order,
                    fromState: null,
                    toState: OrderState::AwaitingPayment,
                    actor: $customerUser,
                    actorType: 'customer',
                    note: 'Pesanan dibuat melalui storefront',
                );

                $orderDiscount = $finalPromoEval['order_discount'];
                $subtotalAfterProductDiscount = max(0, $summary['subtotal'] - $finalPromoEval['product_discount']);
                $targetItemsTaxTotal = $this->taxService->calculate(
                    subtotal: $summary['subtotal'],
                    productDiscount: $finalPromoEval['product_discount'],
                    orderDiscount: $orderDiscount,
                    shippingTotal: 0,
                    shippingDiscount: 0,
                )['tax_total'];

                $validCartItems = $cart->items
                    ->filter(static fn ($item): bool => $lockedVariants->get($item->product_variant_id) !== null)
                    ->values();
                $lastIndex = $validCartItems->count() - 1;
                $allocatedOrderDiscount = 0;
                $allocatedItemTax = 0;

                foreach ($validCartItems as $index => $item) {
                    $variant = $lockedVariants->get($item->product_variant_id);
                    if ($variant === null) {
                        continue;
                    }

                    $variant->loadMissing('product.featuredAsset', 'featuredAsset');

                    $this->inventoryService->deductForOrder($variant, $item->quantity, $order);

                    $itemDiscount = $itemDiscounts[$item->id] ?? 0;
                    $lineTotal = max(0, ($variant->price * $item->quantity) - $itemDiscount);

                    // Allocate order-level discount proportionally so line tax reconciles exactly with order tax
                    if ($orderDiscount > 0 && $subtotalAfterProductDiscount > 0) {
                        $lineOrderDiscount = $index === $lastIndex
                            ? max(0, $orderDiscount - $allocatedOrderDiscount)
                            : (int) round(($lineTotal / $subtotalAfterProductDiscount) * $orderDiscount);
                        $allocatedOrderDiscount += $lineOrderDiscount;
                    } else {
                        $lineOrderDiscount = 0;
                    }

                    $lineTaxableBase = max(0, $lineTotal - $lineOrderDiscount);
                    if (! $tax['enabled'] || $tax['rate'] <= 0.0) {
                        $lineTaxAmount = 0;
                    } elseif ($index === $lastIndex) {
                        $lineTaxAmount = max(0, $targetItemsTaxTotal - $allocatedItemTax);
                    } else {
                        $lineTaxAmount = $this->taxService->calculateLineTax(
                            lineTotal: $lineTaxableBase,
                            enabled: $tax['enabled'],
                            rate: $tax['rate'],
                            inclusive: $tax['inclusive'],
                        );
                        $allocatedItemTax += $lineTaxAmount;
                    }

                    $order->items()->create([
                        'product_id' => $variant->product_id,
                        'product_variant_id' => $variant->id,
                        'product_name' => (string) ($variant->product?->getTranslation('name', $locale) ?? $variant->getTranslation('name', $locale)),
                        'variant_name' => (string) $variant->getTranslation('name', $locale),
                        'sku' => $variant->sku,
                        'unit_price' => $variant->price,
                        'discount_amount' => $itemDiscount,
                        'quantity' => $item->quantity,
                        'line_total' => $lineTotal,
                        'tax_rate' => $tax['rate'],
                        'tax_amount' => $lineTaxAmount,
                        'weight' => $variant->effectiveWeight(),
                        'image_url' => $variant->imageUrl(),
                    ]);
                }

                $incrementedIds = [];
                foreach ($appliedEntries as $entry) {
                    $promoModel = $entry['promotion'];
                    $order->appliedPromotions()->create([
                        'promotion_id' => $promoModel->id,
                        'code' => $promoModel->code,
                        'name' => $promoModel->name,
                        'type' => $promoModel->type,
                        'bucket' => $entry['bucket'],
                        'is_automatic' => $entry['is_automatic'],
                        'discount_amount' => $entry['discount_amount'],
                    ]);

                    if (! in_array($promoModel->id, $incrementedIds, true)) {
                        $promoModel->increment('usage_count');
                        $incrementedIds[] = $promoModel->id;
                    }

                    if ($promoModel->per_customer_limit !== null && $promoModel->per_customer_limit > 0) {
                        $inserted = DB::table('promotion_usages')->insertOrIgnore([
                            'promotion_id' => $promoModel->id,
                            'order_id' => $order->id,
                            'customer_email' => $customerEmail,
                            'user_id' => $customerUser?->id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);

                        if ($inserted === 0) {
                            throw new DomainException('Anda sudah mencapai batas pemakaian untuk kode kupon ini.');
                        }
                    }
                }

                $cart->items()->delete();
                $cart->update([
                    'coupon_code' => null,
                    'shipping_courier' => null,
                    'shipping_service' => null,
                    'shipping_cost' => 0,
                    'shipping_etd' => null,
                ]);

                return [
                    'order' => $order->load('items', 'appliedPromotions'),
                    'activation_token' => $activationToken,
                    'already_placed' => false,
                ];
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($idempotencyKey !== null) {
                $existingOrder = Order::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existingOrder !== null) {
                    return $existingOrder->load('items', 'appliedPromotions');
                }
            }

            throw $exception;
        }

        if (! $result['already_placed']) {
            OrderPlaced::dispatch($result['order'], $result['activation_token']);
        }

        return $result['order'];
    }
}
