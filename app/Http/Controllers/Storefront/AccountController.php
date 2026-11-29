<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\WishlistItem;
use App\Services\PromotionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function __construct(
        private readonly PromotionService $promotionService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);

        return Inertia::render('storefront/account', [
            'tab' => 'profile',
            'orders' => [],
            'wishlist' => [],
        ]);
    }

    public function history(Request $request, string $lang): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $orders = Order::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(static fn (Order $order): array => [
                'code' => $order->code,
                'state' => $order->state->value,
                'state_label' => $order->state->label($lang),
                'can_cancel' => $order->state->canBeCancelledByCustomer(),
                'shipping_tracking_number' => $order->shipping_tracking_number,
                'grand_total' => $order->grand_total,
                'placed_at' => $order->placed_at?->setTimezone('Asia/Jakarta')->format('d M Y, H:i').' WIB',
                'payment_expires_at' => $order->state->value === 'awaiting_payment' ? $order->formattedPaymentExpiresAt() : null,
                'is_payment_expired' => $order->isPaymentExpired(),
            ])
            ->all();

        return Inertia::render('storefront/account', [
            'tab' => 'history',
            'orders' => $orders,
            'wishlist' => [],
        ]);
    }

    public function wishlist(Request $request, string $lang): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $activePromotions = $this->promotionService->activeCatalogPromotions();

        $wishlist = WishlistItem::query()
            ->with([
                'variant.product.featuredAsset',
                'variant.product.collections',
                'variant.product.facetValues',
                'variant.featuredAsset',
                'variant.facetValues',
            ])
            ->where('user_id', $user->id)
            ->latest()
            ->get()
            ->map(function (WishlistItem $item) use ($lang, $activePromotions): array {
                $variant = $item->variant;
                $product = $variant?->product;
                $pricing = $variant !== null
                    ? $this->promotionService->resolveVariantPricing($variant, $product, $activePromotions)
                    : null;

                return [
                    'id' => $item->id,
                    'variant_id' => $item->product_variant_id,
                    'product_slug' => $product !== null ? $product->slug : '',
                    'product_name' => $product !== null ? (string) $product->getTranslation('name', $lang) : '',
                    'variant_name' => $variant !== null ? (string) $variant->getTranslation('name', $lang) : '',
                    'price' => $pricing['price'] ?? 0,
                    'original_price' => $pricing['original_price'] ?? null,
                    'has_discount' => $pricing['has_discount'] ?? false,
                    'discount_percent' => $pricing['discount_percent'] ?? null,
                    'promo_label' => $pricing['promo_label'] ?? null,
                    'image_url' => $variant?->imageUrl(),
                ];
            })
            ->all();

        return Inertia::render('storefront/account', [
            'tab' => 'wishlist',
            'orders' => [],
            'wishlist' => $wishlist,
        ]);
    }

    public function toggleWishlist(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $validated = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
        ]);

        $existing = WishlistItem::query()
            ->where('user_id', $user->id)
            ->where('product_variant_id', $validated['variant_id'])
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return back()->with('success', 'Dihapus dari wishlist.');
        }

        WishlistItem::query()->create([
            'user_id' => $user->id,
            'product_variant_id' => $validated['variant_id'],
        ]);

        return back()->with('success', 'Disimpan ke wishlist.');
    }
}
