<?php

namespace App\Models;

use App\Enums\OrderState;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property string $code
 * @property string|null $idempotency_key
 * @property int|null $user_id
 * @property string|null $session_id
 * @property string $customer_email
 * @property string $customer_name
 * @property string|null $customer_phone
 * @property OrderState $state
 * @property array<string, mixed> $shipping_address
 * @property string|null $shipping_courier
 * @property string|null $shipping_service
 * @property string|null $shipping_etd
 * @property string|null $shipping_tracking_number
 * @property int $subtotal
 * @property int $discount_total
 * @property int $shipping_total
 * @property bool $tax_enabled
 * @property string|null $tax_name
 * @property float $tax_rate
 * @property bool $tax_inclusive
 * @property bool $tax_on_shipping
 * @property int $taxable_amount
 * @property int $tax_total
 * @property int $grand_total
 * @property string|null $coupon_code
 * @property int|null $promotion_id
 * @property string $payment_method
 * @property string|null $payment_receipt_path
 * @property string $payment_receipt_disk
 * @property CarbonImmutable|null $payment_receipt_uploaded_at
 * @property string|null $payment_rejection_reason
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $processing_at
 * @property CarbonImmutable|null $shipped_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $refunded_at
 * @property string|null $cancel_reason
 * @property CarbonImmutable|null $placed_at
 * @property CarbonImmutable|null $payment_expires_at
 * @property CarbonImmutable|null $payment_reminder_sent_at
 * @property string $locale
 * @property string|null $notes
 * @property string|null $fb_fbp
 * @property string|null $fb_fbc
 * @property string|null $fb_client_ip
 * @property string|null $fb_user_agent
 * @property CarbonImmutable|null $meta_purchase_sent_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'vendure_id',
    'code',
    'idempotency_key',
    'user_id',
    'session_id',
    'customer_email',
    'customer_name',
    'customer_phone',
    'state',
    'shipping_address',
    'shipping_courier',
    'shipping_service',
    'shipping_etd',
    'shipping_tracking_number',
    'subtotal',
    'discount_total',
    'shipping_total',
    'tax_enabled',
    'tax_name',
    'tax_rate',
    'tax_inclusive',
    'tax_on_shipping',
    'taxable_amount',
    'tax_total',
    'grand_total',
    'coupon_code',
    'promotion_id',
    'payment_method',
    'payment_receipt_path',
    'payment_receipt_disk',
    'payment_receipt_uploaded_at',
    'payment_rejection_reason',
    'paid_at',
    'processing_at',
    'shipped_at',
    'delivered_at',
    'cancelled_at',
    'refunded_at',
    'cancel_reason',
    'placed_at',
    'payment_expires_at',
    'payment_reminder_sent_at',
    'locale',
    'notes',
    'fb_fbp',
    'fb_fbc',
    'fb_client_ip',
    'fb_user_agent',
    'meta_purchase_sent_at',
])]
class Order extends Model
{
    use Auditable;

    protected static function booted(): void
    {
        static::saved(static function (self $order): void {
            if ($order->wasRecentlyCreated || $order->wasChanged('state')) {
                OrderResource::clearNavigationBadgeCache();
            }
        });

        static::deleted(static function (): void {
            OrderResource::clearNavigationBadgeCache();
        });
    }

    /** @var array<int, string> */
    protected $recordEvents = ['created', 'updated'];

    /**
     * Grace window (in minutes) after payment_expires_at before rejecting receipt uploads
     * and auto-cancelling unpaid orders so last-second customer transfers do not race.
     */
    public const int PAYMENT_GRACE_MINUTES = 5;

    /**
     * Email written by the legacy Vendure ETL for orders whose customer did not
     * map to a user. It is public, so it can never act as the second factor on
     * the guest tracking form.
     */
    public const string LEGACY_PLACEHOLDER_EMAIL = 'legacy@karimasyari.com';

    /** @var array<string, mixed> */
    protected $attributes = [
        'state' => 'awaiting_payment',
        'payment_method' => 'bank_transfer',
        'payment_receipt_disk' => 'local',
        'locale' => 'id',
    ];

    public function hasPaymentReceipt(): bool
    {
        return is_string($this->payment_receipt_path) && trim($this->payment_receipt_path) !== '';
    }

    public function paymentReceiptSignatureHash(): string
    {
        return substr(hash('sha256', (string) $this->payment_receipt_path), 0, 16);
    }

    public function paymentReceiptUrl(): ?string
    {
        if (! $this->hasPaymentReceipt()) {
            return null;
        }

        if (str_starts_with($this->payment_receipt_path, 'http://') || str_starts_with($this->payment_receipt_path, 'https://')) {
            return $this->payment_receipt_path;
        }

        if ($this->payment_receipt_disk === 'r2') {
            $baseUrl = rtrim((string) config('filesystems.disks.r2.url', 'https://media.karimasyari.com'), '/');

            return $baseUrl.'/'.ltrim($this->payment_receipt_path, '/');
        }

        if ($this->payment_receipt_disk === 'public') {
            return Storage::disk('public')->url($this->payment_receipt_path);
        }

        return URL::temporarySignedRoute(
            'storefront.checkout.receipt.download',
            now()->addHours(24),
            [
                'order' => $this->id,
                'hash' => $this->paymentReceiptSignatureHash(),
            ],
        );
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasBuyer(): bool
    {
        return $this->user_id !== null;
    }

    public function isGuestOrder(): bool
    {
        return $this->user_id === null;
    }

    /**
     * Saved addresses belonging to this order's buyer account.
     *
     * @return HasMany<Address, $this>
     */
    public function buyerAddresses(): HasMany
    {
        return $this->hasMany(Address::class, 'user_id', 'user_id');
    }

    /**
     * @return BelongsTo<Promotion, $this>
     */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<OrderPromotion, $this>
     */
    public function appliedPromotions(): HasMany
    {
        return $this->hasMany(OrderPromotion::class);
    }

    /**
     * @return HasMany<OrderStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function needsRefund(): bool
    {
        return $this->state === OrderState::Cancelled
            && $this->paid_at !== null
            && $this->refunded_at === null;
    }

    public function canBeRefunded(): bool
    {
        return $this->state->canBeRefunded()
            && $this->paid_at !== null
            && $this->refunded_at === null;
    }

    public function effectivePaymentExpiresAt(): ?CarbonImmutable
    {
        if ($this->payment_expires_at !== null) {
            return $this->payment_expires_at;
        }

        $anchor = $this->placed_at ?? $this->created_at;
        if ($anchor === null) {
            return null;
        }

        $hours = max(1, SiteSetting::current()->payment_expiry_hours ?: 24);

        return $anchor->addHours($hours);
    }

    public function isPaymentExpired(?CarbonInterface $now = null, int $graceMinutes = 0): bool
    {
        if ($this->state !== OrderState::AwaitingPayment) {
            return false;
        }

        $deadline = $this->effectivePaymentExpiresAt();
        if ($deadline === null) {
            return false;
        }

        $reference = $now !== null ? CarbonImmutable::instance($now) : CarbonImmutable::now();

        return $reference->greaterThan($deadline->addMinutes(max(0, $graceMinutes)));
    }

    public function canExtendPaymentDeadline(): bool
    {
        return $this->state === OrderState::AwaitingPayment;
    }

    public function remainingPaymentSeconds(?CarbonInterface $now = null): ?int
    {
        if ($this->state !== OrderState::AwaitingPayment) {
            return null;
        }

        $deadline = $this->effectivePaymentExpiresAt();
        if ($deadline === null) {
            return null;
        }

        $reference = $now !== null ? CarbonImmutable::instance($now) : CarbonImmutable::now();

        return max(0, (int) $reference->diffInSeconds($deadline, false));
    }

    public function formattedPaymentExpiresAt(?string $locale = null): ?string
    {
        $deadline = $this->effectivePaymentExpiresAt();
        if ($deadline === null) {
            return null;
        }

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $localized = $deadline->setTimezone($timezone);
        $effectiveLocale = $locale ?: ($this->locale ?: 'id');
        $tzLabel = $timezone === 'Asia/Jakarta'
            ? ($effectiveLocale === 'en' ? 'WIB (UTC+7)' : 'WIB')
            : $localized->format('T');

        $localized = $deadline->setTimezone($timezone)->locale($effectiveLocale);
        $formatted = $localized instanceof CarbonInterface
            ? $localized->translatedFormat('d M Y, H:i')
            : $deadline->setTimezone($timezone)->format('d M Y, H:i');

        return $formatted.' '.$tzLabel;
    }

    public function isOwnedBy(?User $user, ?string $sessionId = null): bool
    {
        if ($user !== null && $this->user_id !== null && $this->user_id === $user->id) {
            return true;
        }

        if ($sessionId !== null && $sessionId !== '' && $this->session_id !== null && $this->session_id === $sessionId) {
            return true;
        }

        return false;
    }

    /**
     * Format purchased items and order totals for WhatsApp messages.
     */
    public function formatWhatsAppItemsSummary(string $lang = 'id', int $maxItems = 10): string
    {
        $this->loadMissing('items');

        $isEn = $lang === 'en';
        $formatRupiah = static fn (int $amount): string => 'Rp '.number_format($amount, 0, ',', '.');
        $lines = [];

        if ($this->items->isNotEmpty()) {
            $lines[] = $isEn ? 'Order Items:' : 'Daftar Produk:';
            $visibleItems = $this->items->take(max(1, $maxItems));

            foreach ($visibleItems as $index => $item) {
                $number = $index + 1;
                $productName = trim((string) $item->product_name);

                if ($productName === '') {
                    $fallbackName = $item->product !== null ? $item->product->name : null;
                    if (is_array($fallbackName)) {
                        $fallbackName = $fallbackName[$lang] ?? $fallbackName['id'] ?? $fallbackName['en'] ?? reset($fallbackName) ?: null;
                    }
                    $productName = is_string($fallbackName) && trim($fallbackName) !== ''
                        ? trim($fallbackName)
                        : ($isEn ? 'Product' : 'Produk');
                }

                $variantName = trim((string) $item->variant_name);
                $sku = trim((string) $item->sku);

                $title = "{$number}. {$productName}";
                if ($variantName !== '') {
                    $title .= " ({$variantName})";
                }
                if ($sku !== '') {
                    $title .= " [SKU: {$sku}]";
                }

                $qty = max(1, (int) $item->quantity);
                $unitPrice = (int) $item->unit_price;
                $lineTotal = $item->line_total > 0 ? (int) $item->line_total : ($unitPrice * $qty);

                $lines[] = $title;
                $lines[] = "   {$qty} x {$formatRupiah($unitPrice)} = {$formatRupiah($lineTotal)}";
            }

            $remaining = $this->items->count() - $visibleItems->count();
            if ($remaining > 0) {
                $lines[] = $isEn
                    ? "... and {$remaining} more item(s)"
                    : "... dan {$remaining} produk lainnya";
            }

            $lines[] = '';
        }

        $lines[] = 'Subtotal: '.$formatRupiah((int) $this->subtotal);

        if ((int) $this->discount_total > 0) {
            $lines[] = ($isEn ? 'Discount: -' : 'Diskon: -').$formatRupiah((int) $this->discount_total);
        }

        if ((int) $this->shipping_total > 0) {
            $lines[] = ($isEn ? 'Shipping: ' : 'Ongkos Kirim: ').$formatRupiah((int) $this->shipping_total);
        }

        if ((int) $this->tax_total > 0 && ! $this->tax_inclusive) {
            $taxLabel = $this->tax_name ?: ($isEn ? 'Tax' : 'Pajak');
            $lines[] = "{$taxLabel}: ".$formatRupiah((int) $this->tax_total);
        }

        $lines[] = ($isEn ? 'Grand Total: ' : 'Total Belanja: ').$formatRupiah((int) $this->grand_total);

        return implode("\n", $lines);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => OrderState::class,
            'shipping_address' => 'array',
            'subtotal' => 'integer',
            'discount_total' => 'integer',
            'shipping_total' => 'integer',
            'tax_enabled' => 'boolean',
            'tax_rate' => 'float',
            'tax_inclusive' => 'boolean',
            'tax_on_shipping' => 'boolean',
            'taxable_amount' => 'integer',
            'tax_total' => 'integer',
            'grand_total' => 'integer',
            'payment_receipt_uploaded_at' => 'datetime',
            'paid_at' => 'datetime',
            'processing_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'refunded_at' => 'datetime',
            'placed_at' => 'datetime',
            'payment_expires_at' => 'datetime',
            'payment_reminder_sent_at' => 'datetime',
            'meta_purchase_sent_at' => 'datetime',
        ];
    }
}
