<?php

namespace App\Http\Controllers\Storefront;

use App\Enums\OrderState;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPromotion;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\BankTransferService;
use App\Services\CancelOrderAction;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderAccessService;
use App\Services\OrderTransitionService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly CheckoutService $checkoutService,
        private readonly BankTransferService $bankTransferService,
        private readonly CancelOrderAction $cancelOrderAction,
        private readonly OrderTransitionService $orderTransitionService,
        private readonly OrderAccessService $orderAccess,
    ) {}

    public function index(Request $request, string $lang): Response|RedirectResponse
    {
        $cart = $this->cartService->resolveForRequest($request);
        $cart->load(
            'items.variant.product.featuredAsset',
            'items.variant.product.imageAsset',
            'items.variant.featuredAsset',
            'items.variant.imageAsset',
        );

        if ($cart->items->isEmpty()) {
            return redirect()->route('storefront.cart', ['lang' => $lang]);
        }

        $user = $request->user();
        $summary = $this->cartService->summarize($cart, $user?->email, $user?->id);
        $promo = $summary['promotion'];
        $itemDiscounts = $summary['item_discounts'];

        $addresses = $user?->addresses()
            ->orderByDesc('is_default_shipping')
            ->latest('id')
            ->get()
            ->map(static fn (Address $address): array => $address->toStorefrontArray())
            ->all() ?? [];
        $defaultAddress = $addresses[0] ?? null;

        return Inertia::render('storefront/checkout', [
            'addresses' => $addresses,
            'default_address' => $defaultAddress,
            'cart' => [
                'coupon_code' => $cart->coupon_code,
                'rajaongkir_destination_id' => $cart->rajaongkir_destination_id,
                'shipping_courier' => $cart->shipping_courier,
                'shipping_service' => $cart->shipping_service,
                'shipping_cost' => $cart->shipping_cost,
                'shipping_etd' => $cart->shipping_etd,
                'items' => $cart->items->map(static function ($item) use ($lang, $itemDiscounts): array {
                    $variant = $item->variant;
                    $product = $variant?->product;
                    $unitPrice = $variant !== null ? $variant->price : 0;
                    $compareAtPrice = ($variant !== null && $variant->compare_at_price !== null && $variant->compare_at_price > $unitPrice)
                        ? $variant->compare_at_price
                        : null;
                    $lineTotal = $unitPrice * $item->quantity;
                    $itemDiscount = $itemDiscounts[$item->id] ?? 0;

                    return [
                        'id' => $item->id,
                        'quantity' => $item->quantity,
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

    public function store(Request $request, string $lang): RedirectResponse
    {
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['required', 'email', 'max:150'],
            'customer_phone' => ['required', 'string', 'max:32'],
            'street_line1' => ['required', 'string', 'max:255'],
            'street_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            'province' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['required', 'string', 'max:20'],
            'rajaongkir_destination_id' => ['required', 'string', 'max:32'],
            'shipping_courier' => ['required', 'string', 'max:32'],
            'shipping_service' => ['required', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'address_id' => [
                'nullable',
                'integer',
                Rule::exists('addresses', 'id')->where('user_id', (int) $request->user()?->id),
            ],
            'save_address' => ['nullable', 'boolean'],
        ]);

        $cart = $this->cartService->resolveForRequest($request);
        $user = $request->user();

        try {
            $this->cartService->setShippingResolved(
                $cart,
                (string) $validated['rajaongkir_destination_id'],
                (string) $validated['shipping_courier'],
                (string) $validated['shipping_service'],
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        try {
            $order = $this->checkoutService->placeOrder($cart, [
                'customer_name' => (string) $validated['customer_name'],
                'customer_email' => $user !== null ? $user->email : (string) $validated['customer_email'],
                'customer_phone' => (string) $validated['customer_phone'],
                'shipping_address' => [
                    'full_name' => $validated['customer_name'],
                    'phone' => $validated['customer_phone'],
                    'street_line1' => $validated['street_line1'],
                    'street_line2' => $validated['street_line2'] ?? null,
                    'city' => $validated['city'],
                    'province' => $validated['province'] ?? null,
                    'postal_code' => $validated['postal_code'],
                    'country_code' => 'ID',
                    'rajaongkir_destination_id' => $validated['rajaongkir_destination_id'],
                ],
                'locale' => $lang,
                'notes' => isset($validated['notes']) ? (string) $validated['notes'] : null,
                'session_id' => $request->session()->getId(),
                'idempotency_key' => $validated['idempotency_key'] ?? null,
            ], $user);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($user !== null) {
            $this->syncAddressBook($user, $validated);
        }

        return redirect()->route('storefront.checkout.confirmation', [
            'lang' => $lang,
            'orderCode' => $order->code,
        ]);
    }

    /**
     * Never overwrite a saved address from checkout. Only complete a legacy
     * address that lacks a RajaOngkir destination, or add a new one on request.
     *
     * @param  array<string, mixed>  $validated
     */
    private function syncAddressBook(User $user, array $validated): void
    {
        if (isset($validated['address_id'])) {
            $address = $user->addresses()->whereKey((int) $validated['address_id'])->first();

            if ($address !== null && blank($address->rajaongkir_destination_id)) {
                $address->update([
                    'rajaongkir_destination_id' => (string) $validated['rajaongkir_destination_id'],
                    'city' => $validated['city'],
                    'province' => $validated['province'] ?? $address->province,
                    'postal_code' => $validated['postal_code'],
                ]);
            }

            return;
        }

        if (! (bool) ($validated['save_address'] ?? false)) {
            return;
        }

        $user->addresses()->create([
            'full_name' => $validated['customer_name'],
            'phone' => $validated['customer_phone'],
            'street_line1' => $validated['street_line1'],
            'street_line2' => $validated['street_line2'] ?? null,
            'city' => $validated['city'],
            'province' => $validated['province'] ?? null,
            'postal_code' => $validated['postal_code'],
            'country_code' => 'ID',
            'rajaongkir_destination_id' => (string) $validated['rajaongkir_destination_id'],
            'is_default_shipping' => ! $user->addresses()->where('is_default_shipping', true)->exists(),
            'is_default_billing' => ! $user->addresses()->where('is_default_billing', true)->exists(),
        ]);
    }

    public function confirmation(Request $request, string $lang, string $orderCode): Response|RedirectResponse
    {
        $order = Order::query()->where('code', $orderCode)->firstOrFail();
        if ($redirect = $this->authorizeOrderOwnership($request, $order, $lang)) {
            return $redirect;
        }

        return Inertia::render('storefront/checkout-confirmation', [
            'order' => fn (): array => $this->formatOrder($order, $request, $lang),
        ]);
    }

    public function uploadReceipt(Request $request, string $lang, string $orderCode): RedirectResponse
    {
        $request->validate([
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:5120'],
        ]);

        $order = Order::query()->where('code', $orderCode)->firstOrFail();
        if ($redirect = $this->authorizeOrderOwnership($request, $order, $lang)) {
            return $redirect;
        }
        $file = $request->file('receipt');

        if (! $file instanceof UploadedFile) {
            return back()->with('error', 'File bukti transfer tidak valid.');
        }

        try {
            $this->bankTransferService->uploadReceipt($order, $file, actor: $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('storefront.checkout.success', [
            'lang' => $lang,
            'orderCode' => $order->code,
        ])->with('success', $lang === 'en'
            ? 'Payment proof uploaded successfully. Our team will verify your payment shortly.'
            : 'Bukti transfer berhasil diunggah. Tim kami akan segera memverifikasi pembayaran Anda.');
    }

    public function cancel(Request $request, string $lang, string $orderCode): RedirectResponse
    {
        $validated = $request->validate([
            'cancel_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $order = Order::query()->where('code', $orderCode)->firstOrFail();

        $cancelReason = trim((string) ($validated['cancel_reason'] ?? ''));

        try {
            $this->cancelOrderAction->execute(
                $order,
                $request->user(),
                $this->orderAccess->sessionScopeFor($request, $order),
                $cancelReason !== ''
                    ? $cancelReason
                    : ($lang === 'en' ? 'Cancelled by customer' : 'Dibatalkan oleh pelanggan'),
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $lang === 'en' ? 'Order cancelled successfully.' : 'Pesanan berhasil dibatalkan.');
    }

    public function confirmDelivery(Request $request, string $lang, string $orderCode): RedirectResponse
    {
        $order = Order::query()->where('code', $orderCode)->firstOrFail();

        try {
            $this->orderTransitionService->markDelivered(
                order: $order,
                actor: $request->user(),
                sessionId: $this->orderAccess->sessionScopeFor($request, $order),
                byAdmin: false,
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $lang === 'en'
            ? 'Thank you! Your order has been marked as delivered.'
            : 'Terima kasih! Pesanan Anda telah dikonfirmasi diterima.');
    }

    public function success(Request $request, string $lang, string $orderCode): Response|RedirectResponse
    {
        $order = Order::query()->where('code', $orderCode)->firstOrFail();
        if ($redirect = $this->authorizeOrderOwnership($request, $order, $lang)) {
            return $redirect;
        }

        return Inertia::render('storefront/checkout-confirmation', [
            'order' => fn (): array => $this->formatOrder($order, $request, $lang),
            'isSuccessView' => true,
        ]);
    }

    private function authorizeOrderOwnership(Request $request, Order $order, string $lang): ?RedirectResponse
    {
        if ($this->orderAccess->isGranted($request, $order)) {
            return null;
        }

        // Guests without the placing session are steered to the code + email
        // lookup instead of a dead-end 403. Signed-in non-owners stay 403.
        if ($request->user() === null) {
            return redirect()->route('storefront.track-order', [
                'lang' => $lang,
                'code' => $order->code,
            ])->with('error', $lang === 'en'
                ? 'Please confirm your order code and email to open this order.'
                : 'Konfirmasi kode pesanan dan email Anda untuk membuka pesanan ini.');
        }

        abort(403, 'Anda tidak berhak mengakses pesanan ini.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formatOrder(Order $order, Request $request, string $lang): array
    {
        $order->loadMissing('items', 'appliedPromotions');
        $isOwner = $this->orderAccess->mayManage($request, $order);

        $hasReceipt = $order->payment_receipt_path !== null && $order->payment_receipt_path !== '';
        $isPaymentExpired = ! $hasReceipt
            && $order->isPaymentExpired(graceMinutes: Order::PAYMENT_GRACE_MINUTES);
        $isWithinPaymentGrace = ! $hasReceipt
            && $order->isPaymentExpired()
            && ! $isPaymentExpired;

        $receiptUploadCount = $order->statusHistories()
            ->where('to_state', OrderState::PaymentSubmitted->value)
            ->where('actor_type', 'customer')
            ->count();
        $maxReceiptUploads = 3;

        $settings = SiteSetting::current();
        $adminWhatsappUrl = null;
        $adminWhatsappNumber = SiteSetting::normalizeWhatsappNumber(
            $settings->admin_whatsapp ?: (string) config('services.whatsapp.admin_phone', ''),
        );

        if ($adminWhatsappNumber !== null && $adminWhatsappNumber !== '') {
            $adminWhatsappUrl = "https://wa.me/{$adminWhatsappNumber}?text=".rawurlencode(
                $lang === 'en'
                    ? "Hello Admin, I accidentally uploaded the wrong payment proof for order *{$order->code}*. Please reject the previous proof so I can re-upload the correct one. Thank you."
                    : "Halo Admin, saya salah mengunggah bukti transfer untuk pesanan *{$order->code}*. Mohon bantuannya untuk menolak bukti sebelumnya agar saya bisa mengunggah ulang. Terima kasih.",
            );
        }

        return [
            'code' => $order->code,
            'state' => $order->state->value,
            'state_label' => $isPaymentExpired
                ? ($lang === 'en' ? 'Payment Expired' : 'Kedaluwarsa')
                : $order->state->label($lang),
            'can_cancel' => $isOwner && $order->state->canBeCancelledByCustomer(),
            'can_confirm_delivery' => $isOwner && $order->state->canMarkDelivered(),
            'can_upload_receipt' => $isOwner
                && $order->state === OrderState::AwaitingPayment
                && $order->state->canUploadReceipt()
                && ! $isPaymentExpired
                && $receiptUploadCount < $maxReceiptUploads,
            'receipt_upload_count' => $receiptUploadCount,
            'max_receipt_uploads' => $maxReceiptUploads,
            'needs_refund' => $order->needsRefund(),
            'payment_rejection_reason' => $order->payment_rejection_reason,
            'cancel_reason' => $order->cancel_reason,
            'customer_name' => $isOwner ? $order->customer_name : null,
            'customer_email' => $isOwner ? $order->customer_email : null,
            'customer_phone' => $isOwner ? $order->customer_phone : null,
            'shipping_address' => $isOwner ? $order->shipping_address : null,
            'shipping_courier' => $order->shipping_courier,
            'shipping_service' => $order->shipping_service,
            'shipping_tracking_number' => $order->shipping_tracking_number,
            'subtotal' => $order->subtotal,
            'discount_total' => $order->discount_total,
            'shipping_total' => $order->shipping_total,
            'tax_enabled' => $order->tax_enabled,
            'tax_name' => $order->tax_name ?? 'PPN',
            'tax_rate' => $order->tax_rate,
            'tax_inclusive' => $order->tax_inclusive,
            'taxable_amount' => $order->taxable_amount,
            'tax_total' => $order->tax_total,
            'grand_total' => $order->grand_total,
            'payment_receipt_url' => $isOwner ? $order->paymentReceiptUrl() : null,
            'payment_receipt_type' => $order->payment_receipt_path !== null
                && str_ends_with(strtolower($order->payment_receipt_path), '.pdf') ? 'pdf' : 'image',
            'admin_whatsapp_url' => $adminWhatsappUrl,
            'placed_at' => $order->placed_at?->setTimezone('Asia/Jakarta')->format('d M Y, H:i').' WIB',
            'payment_expires_at' => $order->formattedPaymentExpiresAt($lang),
            'payment_expires_at_iso' => $order->effectivePaymentExpiresAt()?->toIso8601String(),
            'server_now_iso' => now()->toIso8601String(),
            'remaining_payment_seconds' => $order->remainingPaymentSeconds(),
            'is_within_payment_grace' => $isWithinPaymentGrace,
            'is_payment_expired' => $isPaymentExpired,
            'paid_at' => $order->paid_at !== null ? $order->paid_at->setTimezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : null,
            'processing_at' => $order->processing_at !== null ? $order->processing_at->setTimezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : null,
            'shipped_at' => $order->shipped_at !== null ? $order->shipped_at->setTimezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : null,
            'delivered_at' => $order->delivered_at !== null ? $order->delivered_at->setTimezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : null,
            'cancelled_at' => $order->cancelled_at !== null ? $order->cancelled_at->setTimezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : null,
            'refunded_at' => $order->refunded_at !== null ? $order->refunded_at->setTimezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : null,
            'applied_promotions' => $order->appliedPromotions->map(static fn (OrderPromotion $ap): array => [
                'id' => $ap->id,
                'name' => $ap->name,
                'code' => $ap->code,
                'bucket' => $ap->bucket,
                'is_automatic' => $ap->is_automatic,
                'discount_amount' => $ap->discount_amount,
            ])->all(),
            'items' => $order->items->map(static fn (OrderItem $item): array => [
                'id' => $item->id,
                'product_name' => $item->product_name,
                'variant_name' => $item->variant_name,
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
                'image_url' => $item->image_url,
            ])->all(),
        ];
    }
}
