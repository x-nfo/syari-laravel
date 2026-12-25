<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Services\CartService;
use App\Services\PromotionService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CartController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly PromotionService $promotionService,
    ) {}

    public function show(Request $request, string $lang): Response
    {
        $cart = $this->cartService->resolveForRequest($request);
        $cart->load(
            'items.variant.product.featuredAsset',
            'items.variant.product.imageAsset',
            'items.variant.featuredAsset',
            'items.variant.imageAsset',
        );
        $user = $request->user();
        $summary = $this->cartService->summarize($cart, $user?->email, $user?->id);
        $promo = $summary['promotion'];
        $itemDiscounts = $summary['item_discounts'];

        return Inertia::render('storefront/cart', [
            'cart' => [
                'id' => $cart->id,
                'coupon_code' => $cart->coupon_code,
                'coupon_codes' => $cart->normalizedCouponCodes(),
                'shipping_courier' => $cart->shipping_courier,
                'shipping_service' => $cart->shipping_service,
                'shipping_cost' => $cart->shipping_cost,
                'items' => $cart->items->map(static function (CartItem $item) use ($lang, $itemDiscounts): array {
                    $variant = $item->variant;
                    $product = $variant?->product;
                    $unitPrice = $variant !== null ? $variant->price : 0;
                    $compareAtPrice = ($variant !== null && $variant->compare_at_price !== null && $variant->compare_at_price > $unitPrice)
                        ? $variant->compare_at_price
                        : null;
                    $lineTotal = $unitPrice * $item->quantity;
                    $itemDiscount = $itemDiscounts[$item->id] ?? 0;
                    $maxQuantity = ($variant !== null && $variant->track_inventory)
                        ? max(1, min(CartService::MAX_ITEM_QUANTITY, $variant->stock_on_hand))
                        : CartService::MAX_ITEM_QUANTITY;

                    return [
                        'id' => $item->id,
                        'variant_id' => $item->product_variant_id,
                        'quantity' => $item->quantity,
                        'max_quantity' => $maxQuantity,
                        'sku' => $variant !== null ? $variant->sku : '',
                        'product_slug' => $product !== null ? $product->slug : '',
                        'product_name' => $product !== null ? (string) $product->getTranslation('name', $lang) : '',
                        'variant_name' => $variant !== null ? (string) $variant->getTranslation('name', $lang) : '',
                        'unit_price' => $unitPrice,
                        'compare_at_price' => $compareAtPrice,
                        'line_total' => $lineTotal,
                        'item_discount' => $itemDiscount,
                        'final_line_total' => max(0, $lineTotal - $itemDiscount),
                        'image_url' => $variant?->imageUrl(),
                    ];
                })->all(),
            ],
            'summary' => [
                'subtotal' => $summary['subtotal'],
                'product_discount' => $summary['product_discount'],
                'order_discount' => $summary['order_discount'],
                'discount_total' => $summary['discount_total'],
                'shipping_discount' => $summary['shipping_discount'],
                'shipping_total' => $summary['shipping_total'],
                'tax_enabled' => $summary['tax_enabled'],
                'tax_name' => $summary['tax_name'],
                'tax_rate' => $summary['tax_rate'],
                'tax_inclusive' => $summary['tax_inclusive'],
                'tax_on_shipping' => $summary['tax_on_shipping'],
                'taxable_amount' => $summary['taxable_amount'],
                'tax_total' => $summary['tax_total'],
                'grand_total' => $summary['grand_total'],
                'total_weight' => $summary['total_weight'],
                'item_count' => $summary['item_count'],
                'applied_promotion' => $promo !== null ? [
                    'name' => $promo->name,
                    'code' => $promo->code,
                    'is_automatic' => $summary['is_automatic_promotion'],
                    'type' => $promo->type->value,
                    'discount_value' => $promo->discount_value,
                    'summary' => $promo->formattedValue(),
                ] : null,
                'applied_promotions' => array_map(static fn (array $entry): array => [
                    'id' => $entry['promotion']->id,
                    'name' => $entry['promotion']->name,
                    'code' => $entry['promotion']->code,
                    'bucket' => $entry['bucket'],
                    'is_automatic' => $entry['is_automatic'],
                    'type' => $entry['promotion']->type->value,
                    'discount_value' => $entry['promotion']->discount_value,
                    'discount_amount' => $entry['discount_amount'],
                    'summary' => $entry['promotion']->formattedValue(),
                ], $summary['applied_promotions']),
            ],
        ]);
    }

    public function addItem(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['integer', 'min:1', 'max:'.CartService::MAX_ITEM_QUANTITY],
            'open_drawer' => ['sometimes', 'boolean'],
        ]);

        $cart = $this->cartService->resolveForRequest($request);
        $variant = ProductVariant::query()
            ->with('product.collections')
            ->findOrFail((int) $validated['variant_id']);

        try {
            $this->cartService->addItem($cart, $variant, (int) ($validated['quantity'] ?? 1));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $shouldOpenDrawer = $request->boolean('open_drawer', true);
        $quantity = (int) ($validated['quantity'] ?? 1);
        $pricing = $this->promotionService->resolveVariantPricing($variant, $variant->product);

        // Consumed once by the storefront to fire the Meta Pixel AddToCart event.
        $request->session()->flash('meta_pixel', [
            'event' => 'AddToCart',
            'nonce' => (int) round(microtime(true) * 1000),
            'params' => [
                'content_ids' => [(string) $variant->id],
                'content_type' => 'product',
                'value' => $pricing['price'] * $quantity,
                'currency' => 'IDR',
                'contents' => [['id' => (string) $variant->id, 'quantity' => $quantity]],
            ],
        ]);

        if ($shouldOpenDrawer) {
            return back()->with('cart_added', [
                'variant_id' => $variant->id,
                'timestamp' => (int) round(microtime(true) * 1000),
            ]);
        }

        return back();
    }

    public function updateItem(Request $request, int $cartItem): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:'.CartService::MAX_ITEM_QUANTITY],
        ]);

        $cart = $this->cartService->resolveForRequest($request);

        try {
            $this->cartService->updateItemQuantity($cart, $cartItem, (int) $validated['quantity']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }

    public function removeItem(Request $request, int $cartItem): RedirectResponse
    {
        $cart = $this->cartService->resolveForRequest($request);
        $this->cartService->removeItem($cart, $cartItem);

        return back();
    }

    public function applyCoupon(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'coupon_code' => ['required', 'string', 'max:64'],
        ]);

        $cart = $this->cartService->resolveForRequest($request);

        try {
            $this->cartService->applyCoupon($cart, (string) $validated['coupon_code'], $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Kode kupon berhasil diterapkan.');
    }

    public function removeCoupon(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'coupon_code' => ['nullable', 'string', 'max:64'],
        ]);

        $cart = $this->cartService->resolveForRequest($request);
        $this->cartService->removeCoupon($cart, $validated['coupon_code'] ?? null);

        return back()->with('success', 'Kode kupon dihapus.');
    }

    public function setShipping(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'destination_id' => ['required', 'string', 'max:32'],
            'courier' => ['required', 'string', 'max:32'],
            'service' => ['required', 'string', 'max:64'],
        ]);

        $cart = $this->cartService->resolveForRequest($request);

        try {
            $this->cartService->setShippingResolved(
                $cart,
                (string) $validated['destination_id'],
                (string) $validated['courier'],
                (string) $validated['service'],
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }
}
