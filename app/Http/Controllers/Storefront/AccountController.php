<?php

namespace App\Http\Controllers\Storefront;

use App\Enums\OrderState;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Http\Requests\Storefront\StoreCheckoutRequest;
use App\Models\Address;
use App\Models\Order;
use App\Models\WishlistItem;
use App\Services\PromotionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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

        $addresses = $user->addresses()
            ->orderByDesc('is_default_shipping')
            ->orderByDesc('is_default_billing')
            ->latest('id')
            ->get()
            ->map(static fn (Address $address): array => $address->toStorefrontArray())
            ->all();

        return Inertia::render('storefront/account', [
            'tab' => 'profile',
            'orders' => [],
            'wishlist' => [],
            'addresses' => $addresses,
        ]);
    }

    public function updateProfile(Request $request, string $lang): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        if (is_string($request->input('phone'))) {
            $sanitizedPhone = StoreCheckoutRequest::sanitizeString($request->input('phone'));
            $request->merge(['phone' => $sanitizedPhone === '' ? null : $sanitizedPhone]);
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'min:6', 'max:32', 'regex:'.StoreCheckoutRequest::PHONE_REGEX],
        ]);

        $firstName = trim($validated['first_name']);
        $lastName = trim($validated['last_name']);

        $user->update([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'name' => trim("{$firstName} {$lastName}"),
            'phone' => $validated['phone'] ?? null,
        ]);

        return back()->with('success', $lang === 'en' ? 'Profile updated.' : 'Profil berhasil diperbarui.');
    }

    public function updateEmail(Request $request, string $lang): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        }

        $rules = [
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
        ];

        if ($user->has_password) {
            $rules['current_password'] = ['required', 'string', 'current_password'];
        }

        $validated = $request->validate($rules);

        if (strcasecmp($validated['email'], $user->email) !== 0) {
            $user->email = $validated['email'];
            $user->email_verified_at = null;
            $user->save();

            $user->sendEmailVerificationNotification();
        }

        return back()->with('success', $lang === 'en' ? 'Email address updated. Please check your inbox to verify it.' : 'Alamat email diperbarui. Silakan cek kotak masuk untuk verifikasi.');
    }

    public function updatePassword(PasswordUpdateRequest $request, string $lang): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $plainPassword = (string) $request->validated('password');

        $user->forceFill([
            'password' => $plainPassword,
            'has_password' => true,
            'remember_token' => Str::random(60),
        ])->save();

        Auth::logoutOtherDevices($plainPassword);

        return back()->with('success', $lang === 'en' ? 'Password updated.' : 'Password berhasil diperbarui.');
    }

    public function storeAddress(Request $request, string $lang): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $validated = $this->validateAddress($request);

        $user->addresses()->create([
            ...$validated,
            'country_code' => 'ID',
            'is_default_shipping' => ! $user->addresses()->where('is_default_shipping', true)->exists(),
            'is_default_billing' => ! $user->addresses()->where('is_default_billing', true)->exists(),
        ]);

        return back()->with('success', $lang === 'en' ? 'Address added.' : 'Alamat berhasil ditambahkan.');
    }

    public function updateAddress(Request $request, string $lang, Address $address): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);
        abort_unless((int) $address->user_id === (int) $user->id, 404);

        $address->update($this->validateAddress($request, filled($address->rajaongkir_destination_id)));

        return back()->with('success', $lang === 'en' ? 'Address updated.' : 'Alamat berhasil diperbarui.');
    }

    public function destroyAddress(Request $request, string $lang, Address $address): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);
        abort_unless((int) $address->user_id === (int) $user->id, 404);

        $shippingDefault = $address->is_default_shipping;
        $billingDefault = $address->is_default_billing;
        $address->delete();

        if ($shippingDefault || $billingDefault) {
            $replacement = $user->addresses()->latest('id')->first();

            if ($replacement !== null) {
                $replacement->update([
                    'is_default_shipping' => $shippingDefault,
                    'is_default_billing' => $billingDefault,
                ]);
            }
        }

        return back()->with('success', $lang === 'en' ? 'Address removed.' : 'Alamat berhasil dihapus.');
    }

    public function setDefaultAddress(Request $request, string $lang, Address $address): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);
        abort_unless((int) $address->user_id === (int) $user->id, 404);

        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(['shipping', 'billing'])],
        ]);

        $column = $validated['type'] === 'shipping' ? 'is_default_shipping' : 'is_default_billing';

        DB::transaction(function () use ($user, $address, $column): void {
            $user->addresses()->where($column, true)->update([$column => false]);
            $address->update([$column => true]);
        });

        return back()->with('success', $lang === 'en' ? 'Default address updated.' : 'Alamat utama berhasil diperbarui.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAddress(Request $request, bool $requireDestination = true): array
    {
        $sanitized = [];
        foreach (['full_name', 'phone', 'street_line1', 'street_line2', 'city', 'province', 'postal_code', 'rajaongkir_destination_id'] as $field) {
            if ($request->exists($field) && is_string($request->input($field))) {
                $clean = StoreCheckoutRequest::sanitizeString($request->input($field));
                $sanitized[$field] = $clean === '' ? null : $clean;
            }
        }
        if ($sanitized !== []) {
            $request->merge($sanitized);
        }

        return $request->validate([
            'full_name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'string', 'min:6', 'max:32', 'regex:'.StoreCheckoutRequest::PHONE_REGEX],
            'street_line1' => ['required', 'string', 'min:5', 'max:255'],
            'street_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'min:2', 'max:120'],
            'province' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'min:3', 'max:20'],
            'rajaongkir_destination_id' => [$requireDestination ? 'required' : 'nullable', 'string', 'max:32'],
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
                'payment_expires_at' => $order->state === OrderState::AwaitingPayment ? $order->formattedPaymentExpiresAt($lang) : null,
                'payment_expires_at_iso' => $order->state === OrderState::AwaitingPayment ? $order->effectivePaymentExpiresAt()?->toIso8601String() : null,
                'server_now_iso' => now()->toIso8601String(),
                'is_payment_expired' => $order->isPaymentExpired(graceMinutes: Order::PAYMENT_GRACE_MINUTES),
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
                'variant.featuredAsset',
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
