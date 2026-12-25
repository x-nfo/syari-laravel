<?php

namespace App\Http\Middleware;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Collection;
use App\Models\OptionValue;
use App\Models\PopupBanner;
use App\Models\Promotion;
use App\Models\SiteSetting;
use App\Models\WishlistItem;
use App\Services\CartService;
use App\Services\TaxService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * @var string
     */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $routeLang = $request->route('lang');
        $locale = is_string($routeLang) && in_array($routeLang, ['id', 'en'], true)
            ? $routeLang
            : app()->getLocale();
        $cartToken = $request->hasSession() ? $request->session()->get(CartService::SESSION_KEY) : null;
        $user = $request->user();

        $routeName = (string) ($request->route()?->getName() ?? '');
        $isStorefrontRoute = str_starts_with($routeName, 'storefront.');

        $resolveCartState = function () use ($user, $cartToken, $isStorefrontRoute, $locale): array {
            static $cached = null;

            if ($cached !== null) {
                return $cached;
            }

            $activeCart = null;
            if ($user !== null) {
                $activeCart = Cart::query()->where('user_id', $user->id)->first();
            } elseif (is_string($cartToken) && $cartToken !== '') {
                $activeCart = Cart::query()
                    ->where('session_id', $cartToken)
                    ->whereNull('user_id')
                    ->first();
            }

            $cartCount = 0;
            $cartDrawer = [
                'item_count' => 0,
                'subtotal' => 0,
                'discount_total' => 0,
                'estimated_total' => 0,
                'coupon_code' => null,
                'coupon_codes' => [],
                'items' => [],
            ];

            if ($activeCart !== null) {
                if ($isStorefrontRoute) {
                    $activeCart->load([
                        'items.variant.product.featuredAsset',
                        'items.variant.product.imageAsset',
                        'items.variant.featuredAsset',
                        'items.variant.imageAsset',
                        'items.variant.assets',
                        'items.variant.optionValues.optionGroup',
                    ]);

                    $summary = app(CartService::class)->summarize($activeCart, $user?->email, $user?->id);
                    $itemDiscounts = $summary['item_discounts'];
                    $cartCount = $summary['item_count'];
                    $estimatedDiscount = $summary['product_discount'] + $summary['order_discount'];
                    $drawerTax = app(TaxService::class)->calculate(
                        subtotal: $summary['subtotal'],
                        productDiscount: $summary['product_discount'],
                        orderDiscount: $summary['order_discount'],
                        shippingTotal: 0,
                        shippingDiscount: 0,
                    );

                    $cartDrawer = [
                        'item_count' => $summary['item_count'],
                        'subtotal' => $summary['subtotal'],
                        'discount_total' => $estimatedDiscount,
                        'tax_enabled' => $drawerTax['enabled'],
                        'tax_name' => $drawerTax['name'],
                        'tax_rate' => $drawerTax['rate'],
                        'tax_inclusive' => $drawerTax['inclusive'],
                        'tax_total' => $drawerTax['tax_total'],
                        'estimated_total' => $drawerTax['grand_total'],
                        'coupon_code' => $activeCart->coupon_code,
                        'coupon_codes' => $activeCart->normalizedCouponCodes(),
                        'items' => $activeCart->items->map(static function (CartItem $item) use ($locale, $itemDiscounts): array {
                            $variant = $item->variant;
                            $product = $variant?->product;
                            $unitPrice = $variant !== null ? $variant->price : 0;
                            $lineTotal = $unitPrice * $item->quantity;
                            $itemDiscount = $itemDiscounts[$item->id] ?? 0;

                            /** @var list<array{group: string, value: string, is_color: bool}> $options */
                            $options = [];
                            if ($variant !== null) {
                                foreach ($variant->optionValues as $optVal) {
                                    /** @var OptionValue $optVal */
                                    $group = $optVal->optionGroup;
                                    if ($group === null) {
                                        continue;
                                    }
                                    $groupLabel = (string) $group->getTranslation('name', $locale);
                                    $isColor = in_array($group->display_type, ['color_swatch', 'variant_image'], true)
                                        || preg_match('/color|colour|shade|warna/i', $group->code.' '.$groupLabel) === 1;

                                    $options[] = [
                                        'group' => $groupLabel,
                                        'value' => (string) $optVal->getTranslation('name', $locale),
                                        'is_color' => $isColor,
                                    ];
                                }
                                usort($options, static fn (array $a, array $b): int => ($b['is_color'] <=> $a['is_color']));
                            }

                            return [
                                'id' => $item->id,
                                'variant_id' => $item->product_variant_id,
                                'quantity' => $item->quantity,
                                'product_slug' => $product !== null ? $product->slug : '',
                                'product_name' => $product !== null ? (string) $product->getTranslation('name', $locale) : '',
                                'variant_name' => $variant !== null ? (string) $variant->getTranslation('name', $locale) : '',
                                'options' => array_map(
                                    static fn (array $opt): array => [
                                        'group' => $opt['group'],
                                        'value' => $opt['value'],
                                    ],
                                    $options,
                                ),
                                'unit_price' => $unitPrice,
                                'line_total' => $lineTotal,
                                'item_discount' => $itemDiscount,
                                'final_line_total' => max(0, $lineTotal - $itemDiscount),
                                'max_quantity' => ($variant !== null && $variant->track_inventory)
                                    ? max(1, min(CartService::MAX_ITEM_QUANTITY, $variant->stock_on_hand))
                                    : CartService::MAX_ITEM_QUANTITY,
                                'image_url' => $variant?->imageUrl(),
                            ];
                        })->values()->all(),
                    ];
                } else {
                    $cartCount = (int) $activeCart->items()->sum('quantity');
                }
            }

            $cached = [
                'count' => $cartCount,
                'drawer' => $cartDrawer,
            ];

            return $cached;
        };

        $isExcludedFromPopup = $routeName === ''
            || ! $isStorefrontRoute
            || str_starts_with($routeName, 'storefront.cart')
            || str_starts_with($routeName, 'storefront.checkout')
            || str_starts_with($routeName, 'storefront.account');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => $locale,
            'auth' => [
                'user' => $user !== null ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'first_name' => $user->first_name,
                    'last_name' => $user->last_name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'avatar' => $user->avatar,
                    'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                    'has_password' => $user->has_password,
                ] : null,
            ],
            'cartCount' => fn (): int => $resolveCartState()['count'],
            'cartDrawer' => fn (): array => $resolveCartState()['drawer'],
            'wishlistVariantIds' => static function () use ($user, $isStorefrontRoute): array {
                if ($user === null || ! $isStorefrontRoute) {
                    return [];
                }

                return WishlistItem::query()
                    ->where('user_id', $user->id)
                    ->pluck('product_variant_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->values()
                    ->all();
            },
            'hasActiveFlashSale' => static fn (): bool => Cache::remember('promotions:has_active_flash_sale:v1', 60, static function (): bool {
                $now = now();

                return Promotion::query()
                    ->where('is_flash_sale', true)
                    ->where('is_active', true)
                    ->whereNull('code')
                    ->whereNotNull('ends_at')
                    ->where('ends_at', '>', $now)
                    ->where(static fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                    ->where(static fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit'))
                    ->exists();
            }),
            'activePopupBanner' => static function () use ($isExcludedFromPopup, $routeName): ?array {
                if ($isExcludedFromPopup) {
                    return null;
                }

                return PopupBanner::activeForPage(isHomePage: $routeName === 'storefront.home')?->toStorefrontPayload();
            },
            'navCollections' => static fn (): array => Cache::remember("storefront:nav-collections:{$locale}", 300, static function () use ($locale): array {
                return Collection::query()
                    ->where('is_active', true)
                    ->whereNull('parent_id')
                    ->orderBy('sort_order')
                    ->limit(8)
                    ->get()
                    ->map(static fn (Collection $collection): array => [
                        'id' => $collection->id,
                        'slug' => $collection->slug,
                        'name' => (string) $collection->getTranslation('name', $locale),
                    ])
                    ->all();
            }),
            'siteSettings' => static function () use ($locale): array {
                $settings = SiteSetting::current();

                return [
                    'store_name' => $settings->store_name ?: 'Karima Syari',
                    'store_tagline' => $settings->storeTagline($locale),
                    'logo_url' => $settings->logoUrl(),
                    'logo_white_url' => $settings->logoWhiteUrl(),
                    'footer_logo_url' => $settings->footerLogoUrl(),
                    'favicon_url' => $settings->faviconUrl(),
                    'announcement_enabled' => $settings->announcement_enabled,
                    'announcement_text' => $settings->announcementText($locale),
                    'announcement_url' => $settings->announcement_url,
                    'under_construction' => $settings->under_construction,
                    'bank_name' => $settings->bank_name,
                    'bank_account_number' => $settings->bank_account_number,
                    'bank_account_holder' => $settings->bank_account_holder,
                    'payment_expiry_hours' => $settings->payment_expiry_hours ?: 24,
                    'payment_instructions' => $settings->paymentInstructions($locale),
                    'tax_enabled' => $settings->tax_enabled,
                    'tax_name' => $settings->tax_name ?: 'PPN',
                    'tax_rate' => (float) $settings->tax_rate,
                    'tax_inclusive' => $settings->tax_inclusive,
                    'tax_on_shipping' => $settings->tax_on_shipping,
                    'tax_id_number' => $settings->tax_id_number,
                    'contact_whatsapp' => $settings->contact_whatsapp,
                    'whatsapp_url' => $settings->whatsappUrl(),
                    'cs_hours' => $settings->cs_hours,
                    'store_address' => $settings->store_address,
                    'instagram_url' => $settings->instagram_url,
                    'tiktok_url' => $settings->tiktok_url,
                    'shopee_url' => $settings->shopee_url,
                    'tokopedia_url' => $settings->tokopedia_url,
                    'seo_meta_title' => $settings->seo_meta_title,
                    'seo_meta_description' => $settings->seo_meta_description,
                    'seo_og_image_url' => $settings->seoOgImageUrl(),
                ];
            },
            'flash' => [
                'success' => $request->hasSession() ? $request->session()->get('success') : null,
                'error' => $request->hasSession() ? $request->session()->get('error') : null,
                'cart_added' => $request->hasSession() ? $request->session()->get('cart_added') : null,
                'meta_pixel' => $request->hasSession() ? $request->session()->get('meta_pixel') : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
