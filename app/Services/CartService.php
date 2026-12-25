<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\User;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CartService
{
    public const string SESSION_KEY = 'karima_cart_token';

    public const int MAX_ITEM_QUANTITY = 99;

    public function __construct(
        private readonly PromotionService $promotionService,
        private readonly RajaOngkirService $rajaOngkirService,
        private readonly TaxService $taxService,
    ) {}

    public function resolveForRequest(Request $request): Cart
    {
        $user = $request->user();
        if ($user !== null) {
            return $this->resolve($user, null);
        }

        $token = $request->session()->get(self::SESSION_KEY);
        if (! is_string($token) || $token === '') {
            $token = (string) Str::uuid();
            $request->session()->put(self::SESSION_KEY, $token);
        }

        return $this->resolve(null, $token);
    }

    public function resolve(?User $user, ?string $sessionId): Cart
    {
        if ($user !== null) {
            return Cart::query()->firstOrCreate(['user_id' => $user->id]);
        }

        if ($sessionId !== null && $sessionId !== '') {
            return Cart::query()->firstOrCreate(['session_id' => $sessionId, 'user_id' => null]);
        }

        throw new DomainException('Cannot resolve cart without user or session identifier.');
    }

    public function addItem(Cart $cart, ProductVariant $variant, int $quantity = 1): CartItem
    {
        if ($quantity < 1) {
            throw new DomainException('Quantity must be at least 1.');
        }

        if (! $variant->is_enabled) {
            throw new DomainException('Product variant is not available.');
        }

        /** @var CartItem|null $existing */
        $existing = $cart->items()->where('product_variant_id', $variant->id)->first();
        $targetQty = ($existing !== null ? $existing->quantity : 0) + $quantity;

        if ($targetQty > self::MAX_ITEM_QUANTITY) {
            throw new DomainException('Maximum quantity per item is '.self::MAX_ITEM_QUANTITY.'.');
        }

        if (! $variant->hasStockFor($targetQty)) {
            throw new DomainException("Insufficient stock for SKU {$variant->sku}.");
        }

        if ($existing !== null) {
            $existing->update(['quantity' => $targetQty]);

            return $existing->refresh();
        }

        return $cart->items()->create([
            'product_variant_id' => $variant->id,
            'quantity' => $targetQty,
        ]);
    }

    public function updateItemQuantity(Cart $cart, int $cartItemId, int $quantity): ?CartItem
    {
        /** @var CartItem|null $item */
        $item = $cart->items()->with('variant')->find($cartItemId);
        if ($item === null) {
            return null;
        }

        if ($quantity <= 0) {
            $item->delete();

            return null;
        }

        if ($quantity > self::MAX_ITEM_QUANTITY) {
            throw new DomainException('Maximum quantity per item is '.self::MAX_ITEM_QUANTITY.'.');
        }

        if ($item->variant !== null && ! $item->variant->hasStockFor($quantity)) {
            throw new DomainException("Insufficient stock for SKU {$item->variant->sku}.");
        }

        $item->update(['quantity' => $quantity]);

        return $item->refresh();
    }

    public function removeItem(Cart $cart, int $cartItemId): void
    {
        $cart->items()->whereKey($cartItemId)->delete();
    }

    public function applyCoupon(Cart $cart, string $couponCode, ?User $user = null): Promotion
    {
        $cart->loadMissing('items.variant.product');

        $subtotal = 0;
        foreach ($cart->items as $item) {
            if ($item->variant !== null) {
                $subtotal += $item->variant->price * $item->quantity;
            }
        }

        $promotion = $this->promotionService->validateCouponForCart(
            cart: $cart,
            code: $couponCode,
            subtotal: $subtotal,
            customerEmail: $user?->email,
            userId: $user?->id,
        );

        $newCode = strtoupper(trim((string) $promotion->code));
        $existingCodes = $cart->normalizedCouponCodes();

        if (in_array($newCode, $existingCodes, true)) {
            return $promotion;
        }

        foreach ($existingCodes as $existingCode) {
            $existingPromo = $this->promotionService->findValidCoupon($existingCode, $user?->email, $user?->id);
            if ($existingPromo === null) {
                continue;
            }

            if ($existingPromo->type->bucket() === $promotion->type->bucket()) {
                throw new DomainException('Sudah ada kupon untuk kategori yang sama. Hapus kupon sebelumnya terlebih dahulu.');
            }

            if (! $existingPromo->canCombineWith($promotion)) {
                throw new DomainException('Kode kupon ini tidak dapat digabung dengan kupon yang sudah aktif di keranjang.');
            }
        }

        $codes = [...$existingCodes, $newCode];

        $cart->update([
            'coupon_codes' => $codes,
            'coupon_code' => $codes[0],
        ]);

        return $promotion;
    }

    public function removeCoupon(Cart $cart, ?string $couponCode = null): void
    {
        $target = $couponCode !== null ? strtoupper(trim($couponCode)) : '';

        if ($target === '') {
            $cart->update([
                'coupon_code' => null,
                'coupon_codes' => null,
            ]);

            return;
        }

        $remaining = array_values(array_filter(
            $cart->normalizedCouponCodes(),
            static fn (string $code): bool => $code !== $target,
        ));

        $cart->update([
            'coupon_code' => $remaining[0] ?? null,
            'coupon_codes' => $remaining !== [] ? $remaining : null,
        ]);
    }

    public function setShippingResolved(Cart $cart, string $destinationId, string $courier, string $service): Cart
    {
        $destination = (int) $destinationId;
        if ($destination <= 0) {
            throw new DomainException('Kota tujuan pengiriman tidak valid.');
        }

        $option = $this->rajaOngkirService->resolveShippingOption(
            destination: $destination,
            weightGrams: $this->rajaOngkirService->calculateCartWeight($cart),
            courier: $courier,
            service: $service,
        );

        if ($option === null) {
            throw new DomainException('Opsi pengiriman tidak ditemukan. Silakan pilih ulang kurir dan layanan.');
        }

        return $this->setShipping(
            $cart,
            $destinationId,
            $option['courier_code'],
            $option['service'],
            (int) $option['cost'],
            $option['etd'] !== '' ? $option['etd'] : null,
        );
    }

    /**
     * Store an internally-resolved shipping snapshot. Never call this with raw client input.
     */
    public function setShipping(Cart $cart, string $destinationId, string $courier, string $service, int $cost, ?string $etd = null): Cart
    {
        $cart->update([
            'rajaongkir_destination_id' => $destinationId,
            'shipping_courier' => $courier,
            'shipping_service' => $service,
            'shipping_cost' => max(0, $cost),
            'shipping_etd' => $etd,
        ]);

        return $cart->refresh();
    }

    public function mergeGuestCartIntoUser(string $sessionId, User $user): Cart
    {
        $userCart = $this->resolve($user, null);
        $guestCart = Cart::query()
            ->with('items.variant')
            ->where('session_id', $sessionId)
            ->whereNull('user_id')
            ->first();

        if ($guestCart === null) {
            return $userCart;
        }

        foreach ($guestCart->items as $item) {
            if ($item->variant === null || ! $item->variant->is_enabled) {
                continue;
            }

            try {
                $this->addItem($userCart, $item->variant, $item->quantity);
            } catch (DomainException) {
                // Skip items exceeding stock during cart merge
            }
        }

        $guestCodes = $guestCart->normalizedCouponCodes();
        if ($guestCodes !== []) {
            $userCart->refresh();
            foreach ($guestCodes as $guestCode) {
                try {
                    $this->applyCoupon($userCart, $guestCode, $user);
                } catch (DomainException) {
                    // Skip invalid or non-stackable guest coupons during cart merge
                }
            }
        }

        $guestCart->delete();

        return $userCart->refresh();
    }

    /**
     * Compute complete cart pricing and weight summary with controlled promotion stacking.
     *
     * @return array{
     *     subtotal: int,
     *     product_discount: int,
     *     order_discount: int,
     *     discount_total: int,
     *     shipping_discount: int,
     *     shipping_total: int,
     *     tax_enabled: bool,
     *     tax_name: string,
     *     tax_rate: float,
     *     tax_inclusive: bool,
     *     tax_on_shipping: bool,
     *     taxable_amount: int,
     *     tax_total: int,
     *     tax_id_number: string|null,
     *     grand_total: int,
     *     total_weight: int,
     *     item_count: int,
     *     promotion: Promotion|null,
     *     applied_promotions: array<int, array{promotion: Promotion, bucket: string, is_automatic: bool, discount_amount: int}>,
     *     is_automatic_promotion: bool,
     *     item_discounts: array<int, int>
     * }
     */
    public function summarize(Cart $cart, ?string $customerEmail = null, ?int $userId = null): array
    {
        $cart->loadMissing('items.variant.product');

        $subtotal = 0;
        $itemCount = 0;

        foreach ($cart->items as $item) {
            if ($item->variant === null) {
                continue;
            }

            $subtotal += $item->variant->price * $item->quantity;
            $itemCount += $item->quantity;
        }

        $shippingTotal = max(0, $cart->shipping_cost);
        $promoResult = $this->promotionService->calculateForCart(
            cart: $cart,
            subtotal: $subtotal,
            shippingCost: $shippingTotal,
            customerEmail: $customerEmail,
            userId: $userId ?? $cart->user_id,
        );
        $discountTotal = $promoResult['discount_total'];
        $shippingDiscount = $promoResult['shipping_discount'];
        $tax = $this->taxService->calculate(
            subtotal: $subtotal,
            productDiscount: $promoResult['product_discount'],
            orderDiscount: $promoResult['order_discount'],
            shippingTotal: $shippingTotal,
            shippingDiscount: $shippingDiscount,
        );
        $grandTotal = $tax['grand_total'];
        $totalWeight = $this->rajaOngkirService->calculateCartWeight($cart);

        return [
            'subtotal' => $subtotal,
            'product_discount' => $promoResult['product_discount'],
            'order_discount' => $promoResult['order_discount'],
            'discount_total' => $discountTotal,
            'shipping_discount' => $shippingDiscount,
            'shipping_total' => $shippingTotal,
            'tax_enabled' => $tax['enabled'],
            'tax_name' => $tax['name'],
            'tax_rate' => $tax['rate'],
            'tax_inclusive' => $tax['inclusive'],
            'tax_on_shipping' => $tax['tax_on_shipping'],
            'taxable_amount' => $tax['taxable_amount'],
            'tax_total' => $tax['tax_total'],
            'tax_id_number' => $tax['tax_id_number'],
            'grand_total' => $grandTotal,
            'total_weight' => $totalWeight,
            'item_count' => $itemCount,
            'promotion' => $promoResult['promotion'],
            'applied_promotions' => $promoResult['applied_promotions'],
            'is_automatic_promotion' => $promoResult['is_automatic'],
            'item_discounts' => $promoResult['item_discounts'],
        ];
    }
}
