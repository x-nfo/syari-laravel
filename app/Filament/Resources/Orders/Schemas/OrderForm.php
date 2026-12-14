<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Enums\OrderState;
use App\Enums\UserRole;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Address;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\TaxService;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

class OrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Informasi Pesanan')
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')
                            ->label('Kode Pesanan')
                            ->disabled(),
                        Placeholder::make('state_display')
                            ->label('Status Pesanan')
                            ->content(static function (?Order $record): HtmlString|string {
                                if ($record === null) {
                                    return '-';
                                }

                                $label = e($record->state->label('id'));
                                $badgeClass = match ($record->state) {
                                    OrderState::AwaitingPayment => 'background:#fef3c7;color:#92400e;',
                                    OrderState::PaymentSubmitted => 'background:#e0f2fe;color:#075985;',
                                    OrderState::Paid, OrderState::Delivered => 'background:#dcfce7;color:#166534;',
                                    OrderState::Processing, OrderState::Shipped => 'background:#ede9fe;color:#5b21b6;',
                                    OrderState::Cancelled => 'background:#fee2e2;color:#991b1b;',
                                    OrderState::Refunded => 'background:#f3f4f6;color:#374151;',
                                };

                                $refundNotice = $record->needsRefund()
                                    ? '<span style="margin-left:8px;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#fef2f2;color:#b91c1c;">Perlu Refund</span>'
                                    : '';

                                return new HtmlString(
                                    "<span style=\"display:inline-block;padding:4px 12px;border-radius:999px;font-size:12px;font-weight:700;{$badgeClass}\">{$label}</span>{$refundNotice}"
                                );
                            })
                            ->helperText('Transisi status dikontrol melalui tombol aksi di kanan atas untuk menjaga validitas state machine, timestamp, stok, dan email notifikasi.'),
                        TextInput::make('customer_name')
                            ->label('Nama Pelanggan')
                            ->required(),
                        TextInput::make('customer_email')
                            ->label('Email Pelanggan')
                            ->email()
                            ->required(),
                        TextInput::make('customer_phone')
                            ->label('No. HP'),
                        TextInput::make('grand_total')
                            ->label('Total Tagihan (Rp)')
                            ->numeric()
                            ->disabled(),
                        Placeholder::make('tax_snapshot_summary')
                            ->label('Rincian Pajak (Snapshot Transaksi)')
                            ->columnSpanFull()
                            ->content(static function (?Order $record): string {
                                if ($record === null) {
                                    return '-';
                                }

                                if (! $record->tax_enabled || $record->tax_rate <= 0) {
                                    return 'Tidak dikenakan pajak (Non-PKP / Pajak nonaktif saat transaksi dibuat)';
                                }

                                $taxName = $record->tax_name ?: 'PPN';
                                $rate = TaxService::formatRate($record->tax_rate);
                                $mode = $record->tax_inclusive ? 'Inklusif' : 'Eksklusif';
                                $dpp = 'Rp '.number_format($record->taxable_amount, 0, ',', '.');
                                $tax = 'Rp '.number_format($record->tax_total, 0, ',', '.');

                                return "{$taxName} {$rate}% ({$mode}) — DPP: {$dpp} | Pajak: {$tax}";
                            }),
                        Placeholder::make('lifecycle_timestamps')
                            ->label('Timeline Transaksi')
                            ->columnSpanFull()
                            ->content(static function (?Order $record): HtmlString|string {
                                if ($record === null) {
                                    return '-';
                                }

                                $rows = array_filter([
                                    $record->placed_at !== null ? 'Dibuat: '.$record->placed_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
                                    $record->payment_expires_at !== null ? 'Batas Bayar: '.$record->payment_expires_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
                                    $record->payment_reminder_sent_at !== null ? 'Pengingat Terkirim: '.$record->payment_reminder_sent_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
                                    $record->payment_receipt_uploaded_at !== null ? 'Bukti Diunggah: '.$record->payment_receipt_uploaded_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
                                    $record->paid_at !== null ? 'Terverifikasi Lunas: '.$record->paid_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
                                    $record->processing_at !== null ? 'Diproses: '.$record->processing_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
                                    $record->shipped_at !== null ? 'Dikirim: '.$record->shipped_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
                                    $record->delivered_at !== null ? 'Selesai: '.$record->delivered_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
                                    $record->cancelled_at !== null ? 'Dibatalkan: '.$record->cancelled_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
                                    $record->refunded_at !== null ? 'Dana Dikembalikan: '.$record->refunded_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
                                ]);

                                $extra = [];
                                if ($record->state === OrderState::AwaitingPayment && $record->effectivePaymentExpiresAt() !== null) {
                                    $deadlineLabel = e((string) $record->formattedPaymentExpiresAt('id'));
                                    if ($record->isPaymentExpired()) {
                                        $extra[] = "<div style=\"margin-top:6px;color:#b91c1c;\"><strong>Status Batas Bayar:</strong> Melewati jatuh tempo ({$deadlineLabel}) — akan segera dibatalkan otomatis atau perpanjang via tombol di kanan atas.</div>";
                                    } else {
                                        $extra[] = "<div style=\"margin-top:6px;color:#92400e;\"><strong>Jatuh Tempo Pembayaran:</strong> {$deadlineLabel}</div>";
                                    }
                                }
                                if ($record->payment_rejection_reason !== null && $record->payment_rejection_reason !== '') {
                                    $extra[] = '<div style="margin-top:6px;color:#b45309;"><strong>Alasan Penolakan Bukti Terakhir:</strong> '.e($record->payment_rejection_reason).'</div>';
                                }
                                if ($record->cancel_reason !== null && $record->cancel_reason !== '') {
                                    $extra[] = '<div style="margin-top:6px;color:#b91c1c;"><strong>Alasan Pembatalan:</strong> '.e($record->cancel_reason).'</div>';
                                }

                                if ($rows === [] && $extra === []) {
                                    return '-';
                                }

                                return new HtmlString(
                                    '<div style="font-size:13px;line-height:1.6;">'.e(implode(' · ', $rows)).implode('', $extra).'</div>'
                                );
                            }),
                        Placeholder::make('applied_promotions_summary')
                            ->label('Promo / Kupon Diterapkan')
                            ->columnSpanFull()
                            ->content(static function (?Order $record): string {
                                if ($record === null) {
                                    return '-';
                                }

                                $applied = $record->appliedPromotions()->get();
                                if ($applied->isEmpty()) {
                                    if ($record->coupon_code !== null) {
                                        return "{$record->coupon_code} (-Rp ".number_format($record->discount_total, 0, ',', '.').')';
                                    }

                                    return 'Tidak ada promo';
                                }

                                return $applied
                                    ->map(static fn ($ap): string => ($ap->code ?: 'OTOMATIS')." — {$ap->name} (-Rp ".number_format($ap->discount_amount, 0, ',', '.').')')
                                    ->implode(' | ');
                            }),
                    ]),

                Section::make('Produk Dipesan')
                    ->columns(1)
                    ->schema([
                        Placeholder::make('order_items_detail')
                            ->label('Rincian Item (Snapshot Pesanan)')
                            ->content(static fn (?Order $record): HtmlString|string => self::orderItemsContent($record)),
                    ]),

                Section::make('Informasi Pembeli & Pengiriman')
                    ->columns(2)
                    ->schema([
                        Placeholder::make('buyer_profile')
                            ->label('Profil Akun Pembeli')
                            ->content(static fn (?Order $record): HtmlString|string => self::buyerProfileContent($record)),
                        Placeholder::make('shipping_address_snapshot')
                            ->label('Alamat Pengiriman (Snapshot Pesanan)')
                            ->content(static fn (?Order $record): HtmlString|string => self::shippingSnapshotContent($record)),
                        Select::make('buyer_address_id')
                            ->label('Selaraskan dengan Alamat Tersimpan Pembeli')
                            ->options(static fn (?Order $record): array => self::buyerAddressOptions($record))
                            ->afterStateHydrated(static function (Select $component, ?Order $record): void {
                                $component->state(self::matchingBuyerAddressId($record));
                            })
                            ->visible(static fn (?Order $record): bool => self::canApplyBuyerAddress($record))
                            ->helperText('Hanya alamat milik akun pembeli pesanan ini yang ditampilkan. Memilih alamat akan menimpa snapshot pengiriman saat disimpan dan tercatat pada audit log pesanan.')
                            ->columnSpanFull(),
                        Placeholder::make('buyer_address_comparison')
                            ->label('Perbandingan Snapshot vs Alamat Tersimpan')
                            ->visible(static fn (?Order $record): bool => self::canViewBuyerAddressBook($record))
                            ->content(static fn (?Order $record): string => self::addressComparisonContent($record))
                            ->columnSpanFull(),
                        TextInput::make('shipping_courier')
                            ->label('Kurir'),
                        TextInput::make('shipping_service')
                            ->label('Layanan'),
                        TextInput::make('shipping_etd')
                            ->label('Estimasi Tiba (ETD)')
                            ->maxLength(64),
                        TextInput::make('shipping_total')
                            ->label('Ongkir (Rp)')
                            ->numeric()
                            ->disabled(),
                        TextInput::make('shipping_tracking_number')
                            ->label('Nomor Resi Pengiriman')
                            ->placeholder('Masukkan nomor resi...'),
                        Textarea::make('notes')
                            ->label('Catatan')
                            ->columnSpanFull(),
                    ]),

                Section::make('Bukti Transfer Bank')
                    ->schema([
                        Placeholder::make('payment_receipt_preview')
                            ->label('Preview Bukti Pembayaran')
                            ->content(function (?Order $record): HtmlString|string {
                                $url = $record?->paymentReceiptUrl();
                                if ($url === null) {
                                    return 'Belum ada bukti transfer yang diunggah.';
                                }

                                $safeUrl = e($url);

                                return new HtmlString(
                                    '<div class="space-y-2">'
                                    ."<a href=\"{$safeUrl}\" target=\"_blank\" rel=\"noopener\" class=\"text-primary-600 underline font-medium\">Buka Bukti Transfer di Tab Baru &rarr;</a>"
                                    ."<div class=\"mt-2\"><img src=\"{$safeUrl}\" alt=\"Bukti Transfer\" style=\"max-height:360px;border-radius:8px;border:1px solid #e5e7eb;\" /></div>"
                                    .'</div>'
                                );
                            }),
                    ]),

                Section::make('Riwayat Perubahan Status (Audit Trail)')
                    ->collapsed(false)
                    ->schema([
                        Placeholder::make('status_history_timeline')
                            ->label('')
                            ->content(static function (?Order $record): HtmlString|string {
                                if ($record === null) {
                                    return '-';
                                }

                                $histories = $record->statusHistories()->with('actor')->get();
                                if ($histories->isEmpty()) {
                                    return 'Belum ada catatan riwayat perubahan status.';
                                }

                                $itemsHtml = $histories->map(static function (OrderStatusHistory $entry): string {
                                    $fromLabel = $entry->from_state !== null ? e($entry->from_state->label('id')) : 'Baru';
                                    $toLabel = e($entry->to_state->label('id'));
                                    $timestamp = $entry->created_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB';
                                    $actorName = $entry->actor !== null
                                        ? e($entry->actor->name).' ('.e($entry->actor_type).')'
                                        : e(ucfirst($entry->actor_type));
                                    $noteHtml = $entry->note !== null && $entry->note !== ''
                                        ? '<div style="margin-top:2px;color:#4b5563;font-size:12px;">'.e($entry->note).'</div>'
                                        : '';

                                    return '<div style="padding:8px 0;border-bottom:1px solid #e5e7eb;">'
                                        ."<div style=\"font-size:13px;\"><strong>{$fromLabel} &rarr; {$toLabel}</strong> "
                                        ."<span style=\"color:#6b7280;font-size:12px;\">&bull; {$timestamp} &bull; {$actorName}</span></div>"
                                        .$noteHtml
                                        .'</div>';
                                })->implode('');

                                return new HtmlString("<div>{$itemsHtml}</div>");
                            }),
                    ]),
            ]);
    }

    /**
     * Render the ordered line items from the order snapshot.
     *
     * Snapshot columns (product_name / variant_name / sku / image_url) are the source of
     * truth; the live product/variant is only read as a fallback so soft-deleted catalog
     * records never blank out a historical order.
     */
    private static function orderItemsContent(?Order $record): HtmlString|string
    {
        if (! $record instanceof Order) {
            return '-';
        }

        $items = $record->items()->get();

        if ($items->isEmpty()) {
            return 'Tidak ada rincian item tersimpan untuk pesanan ini.';
        }

        $rows = $items->map(static function (OrderItem $item): string {
            $variant = null;
            if (! filled($item->product_name) || ! filled($item->image_url)) {
                $variant = $item->variant()->withTrashed()->with(['product' => static fn ($query) => $query->withTrashed()])->first();
            }

            $productName = filled($item->product_name)
                ? $item->product_name
                : (string) ($variant?->product?->getTranslation('name', 'id') ?? '-');
            $variantName = filled($item->variant_name) ? $item->variant_name : (string) ($variant?->getTranslation('name', 'id') ?? '-');
            $sku = filled($item->sku) ? $item->sku : (string) ($variant->sku ?? '-');
            $imageUrl = $item->image_url ?: $variant?->imageUrl();

            $thumb = $imageUrl !== null
                ? '<img src="'.e($imageUrl).'" alt="'.e($productName).'" style="width:44px;height:44px;object-fit:cover;border-radius:6px;border:1px solid #e5e7eb;" />'
                : '<div style="width:44px;height:44px;border-radius:6px;border:1px dashed #d1d5db;"></div>';

            $meta = [];
            if ($variantName !== '' && $variantName !== '-') {
                $meta[] = e($variantName);
            }
            if ($sku !== '' && $sku !== '-') {
                $meta[] = 'SKU: '.e($sku);
            }
            if ($item->weight > 0) {
                $meta[] = number_format($item->weight, 0, ',', '.').' g';
            }
            if ($item->discount_amount > 0) {
                $meta[] = 'Diskon: -Rp '.number_format($item->discount_amount, 0, ',', '.');
            }
            if ($item->tax_amount > 0) {
                $meta[] = 'Pajak: Rp '.number_format($item->tax_amount, 0, ',', '.');
            }

            return '<tr style="border-bottom:1px solid #e5e7eb;">'
                .'<td style="padding:8px 8px 8px 0;vertical-align:top;">'.$thumb.'</td>'
                .'<td style="padding:8px 8px 8px 0;vertical-align:top;">'
                .'<div style="font-size:13px;font-weight:600;">'.e($productName).'</div>'
                .($meta === [] ? '' : '<div style="font-size:12px;color:#6b7280;">'.implode(' &bull; ', $meta).'</div>')
                .'</td>'
                .'<td style="padding:8px;vertical-align:top;font-size:13px;text-align:center;">'.$item->quantity.'</td>'
                .'<td style="padding:8px;vertical-align:top;font-size:13px;text-align:right;white-space:nowrap;">Rp '.number_format($item->unit_price, 0, ',', '.').'</td>'
                .'<td style="padding:8px 0 8px 8px;vertical-align:top;font-size:13px;text-align:right;white-space:nowrap;font-weight:600;">Rp '.number_format($item->line_total, 0, ',', '.').'</td>'
                .'</tr>';
        })->implode('');

        $totals = [
            'Subtotal' => $record->subtotal,
            'Diskon' => $record->discount_total,
            'Ongkir' => $record->shipping_total,
            'Pajak' => $record->tax_total,
            'Grand Total' => $record->grand_total,
        ];

        $totalsHtml = '';
        foreach ($totals as $label => $amount) {
            $prefix = $label === 'Diskon' && $amount > 0 ? '-Rp ' : 'Rp ';
            $totalsHtml .= '<div><strong>'.e($label).':</strong> '.$prefix.number_format((int) $amount, 0, ',', '.').'</div>';
        }

        return new HtmlString(
            '<div style="overflow-x:auto;">'
            .'<table style="width:100%;border-collapse:collapse;font-size:13px;">'
            .'<thead><tr style="border-bottom:2px solid #e5e7eb;text-align:left;font-size:12px;color:#6b7280;">'
            .'<th style="padding:0 8px 6px 0;"></th>'
            .'<th style="padding:0 8px 6px 0;">Produk</th>'
            .'<th style="padding:0 8px 6px;text-align:center;">Qty</th>'
            .'<th style="padding:0 8px 6px;text-align:right;">Harga</th>'
            .'<th style="padding:0 0 6px 8px;text-align:right;">Total</th>'
            .'</tr></thead><tbody>'.$rows.'</tbody></table>'
            .'</div>'
            .'<div style="margin-top:10px;font-size:13px;line-height:1.6;">'.$totalsHtml.'</div>'
        );
    }

    private static function buyerProfileContent(?Order $record): HtmlString|string
    {
        if (! $record instanceof Order) {
            return '-';
        }

        $buyer = $record->user;

        if (! $buyer instanceof User) {
            return 'Pesanan tamu (guest) — tidak terhubung ke akun pembeli. Data pengiriman hanya tersedia dari snapshot pesanan.';
        }

        $actor = auth()->user();
        $canViewSensitive = $buyer->isCustomer()
            || ($actor instanceof User && Gate::allows('view', $buyer));

        $roleLabel = $buyer->role === UserRole::Admin ? 'Staf / Admin' : 'Pelanggan';
        $lines = [
            '<div><strong>'.e($buyer->name).'</strong> <span style="margin-left:6px;color:#6b7280;">'.e($roleLabel).'</span></div>',
        ];

        if ($canViewSensitive) {
            $lines[] = '<div>Email: '.e($buyer->email).'</div>';
            $lines[] = '<div>Telepon/WhatsApp: '.e($buyer->phone ?: '-').'</div>';
            $lines[] = '<div>Verifikasi Email: '.($buyer->email_verified_at !== null ? 'Terverifikasi' : 'Belum terverifikasi').'</div>';
        } else {
            $lines[] = '<div style="color:#92400e;">Profil staf internal — data kontak akun disembunyikan sesuai UserPolicy.</div>';
        }

        if ($actor instanceof User && Gate::allows('update', $buyer)) {
            $profileUrl = e($buyer->isCustomer()
                ? CustomerResource::getUrl('edit', ['record' => $buyer])
                : UserResource::getUrl('edit', ['record' => $buyer]));
            $lines[] = '<div style="margin-top:4px;"><a href="'.$profileUrl.'" class="text-primary-600 underline font-medium">Buka profil pengguna &rarr;</a></div>';
        }

        return new HtmlString('<div style="font-size:13px;line-height:1.6;">'.implode('', $lines).'</div>');
    }

    private static function shippingSnapshotContent(?Order $record): HtmlString|string
    {
        if (! $record instanceof Order) {
            return '-';
        }

        $address = $record->shipping_address;

        if ($address === []) {
            return 'Snapshot alamat pengiriman tidak tersedia.';
        }

        $street = implode(', ', array_filter([
            $address['street_line1'] ?? $address['streetLine1'] ?? null,
            $address['street_line2'] ?? $address['streetLine2'] ?? null,
        ], static fn (mixed $value): bool => filled($value)));

        $region = implode(', ', array_filter([
            $address['city'] ?? null,
            $address['province'] ?? null,
            $address['postal_code'] ?? $address['postalCode'] ?? null,
        ], static fn (mixed $value): bool => filled($value)));

        $rows = [
            'Penerima' => $address['full_name'] ?? $address['fullName'] ?? $record->customer_name,
            'Telepon' => $address['phone'] ?? $address['phoneNumber'] ?? $record->customer_phone,
            'Alamat' => $street,
            'Kota/Wilayah' => $region,
            'Negara' => $address['country_code'] ?? $address['countryCode'] ?? null,
            'Wilayah RajaOngkir' => $address['rajaongkir_destination_id']
                ?? (is_array($address['customFields'] ?? null) ? ($address['customFields']['rajaOngkirDestinationId'] ?? null) : null),
        ];

        $html = '<div style="font-size:13px;line-height:1.6;">';
        foreach ($rows as $label => $value) {
            if (! filled($value)) {
                continue;
            }

            $html .= '<div><strong>'.e($label).':</strong> '.e((string) $value).'</div>';
        }
        $html .= '</div>';

        return new HtmlString($html);
    }

    /**
     * @return array<int, string>
     */
    public static function buyerAddressOptions(?Order $record): array
    {
        if (! $record instanceof Order || $record->user_id === null) {
            return [];
        }

        $buyer = $record->user;

        if (! $buyer instanceof User || ! $buyer->isCustomer()) {
            return [];
        }

        return $buyer->addresses()
            ->orderByDesc('is_default_shipping')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(static function (Address $address): array {
                $label = implode(' · ', array_filter([
                    $address->full_name,
                    $address->street_line1,
                    $address->city,
                    $address->province,
                    $address->postal_code,
                ], static fn (mixed $value): bool => filled($value)));

                return [
                    $address->id => $label.($address->is_default_shipping ? ' (Utama)' : ''),
                ];
            })
            ->all();
    }

    public static function matchingBuyerAddress(?Order $record): ?Address
    {
        if (! $record instanceof Order || $record->user_id === null) {
            return null;
        }

        $buyer = $record->user;

        if (! $buyer instanceof User) {
            return null;
        }

        $snapshot = $record->shipping_address;

        return $buyer->addresses()
            ->orderByDesc('is_default_shipping')
            ->orderBy('id')
            ->get()
            ->first(static fn (Address $address): bool => self::snapshotMatchesAddress($snapshot, $address));
    }

    public static function matchingBuyerAddressId(?Order $record): ?string
    {
        $address = self::matchingBuyerAddress($record);

        return $address !== null ? (string) $address->id : null;
    }

    /**
     * @return array<string, string|null>
     */
    public static function addressSnapshot(Address $address): array
    {
        return [
            'full_name' => $address->full_name,
            'phone' => $address->phone,
            'street_line1' => $address->street_line1,
            'street_line2' => $address->street_line2,
            'city' => $address->city,
            'province' => $address->province,
            'postal_code' => $address->postal_code,
            'country_code' => $address->country_code,
            'rajaongkir_destination_id' => $address->rajaongkir_destination_id,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private static function snapshotMatchesAddress(array $snapshot, Address $address): bool
    {
        foreach (self::addressSnapshot($address) as $key => $value) {
            if (self::normalizeComparable($snapshot[$key] ?? null) !== self::normalizeComparable($value)) {
                return false;
            }
        }

        return true;
    }

    private static function normalizeComparable(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }

    private static function canViewBuyerAddressBook(?Order $record): bool
    {
        if (! $record instanceof Order || $record->user_id === null) {
            return false;
        }

        $buyer = $record->user;

        if (! $buyer instanceof User) {
            return false;
        }

        if ($buyer->isCustomer()) {
            return true;
        }

        $actor = auth()->user();

        return $actor instanceof User && Gate::allows('view', $buyer);
    }

    private static function canApplyBuyerAddress(?Order $record): bool
    {
        if (! self::canViewBuyerAddressBook($record)) {
            return false;
        }

        return Gate::allows('update', $record) && self::buyerAddressOptions($record) !== [];
    }

    private static function addressComparisonContent(?Order $record): string
    {
        if (! $record instanceof Order) {
            return '-';
        }

        if ($record->user_id === null) {
            return 'Pesanan tamu tidak memiliki buku alamat pembeli untuk dibandingkan.';
        }

        $buyer = $record->user;

        if (! $buyer instanceof User) {
            return 'Akun pembeli tidak ditemukan.';
        }

        $addresses = $buyer->addresses()
            ->orderByDesc('is_default_shipping')
            ->orderBy('id')
            ->get();

        if ($addresses->isEmpty()) {
            return 'Akun pembeli belum memiliki alamat tersimpan.';
        }

        $snapshot = $record->shipping_address;
        $matched = $addresses->first(static fn (Address $address): bool => self::snapshotMatchesAddress($snapshot, $address));

        if (! $matched instanceof Address) {
            return 'Snapshot pengiriman belum cocok dengan alamat tersimpan mana pun. Pilih salah satu alamat di atas bila ingin menyelaraskan.';
        }

        $labels = [
            'full_name' => 'Penerima',
            'phone' => 'Telepon',
            'street_line1' => 'Alamat',
            'street_line2' => 'Alamat 2',
            'city' => 'Kota',
            'province' => 'Provinsi',
            'postal_code' => 'Kode Pos',
            'country_code' => 'Negara',
            'rajaongkir_destination_id' => 'Wilayah RajaOngkir',
        ];

        $differences = [];
        foreach ($labels as $key => $label) {
            if (self::normalizeComparable($snapshot[$key] ?? null) !== self::normalizeComparable($matched->{$key})) {
                $differences[] = $label;
            }
        }

        if ($differences === []) {
            return 'Snapshot pengiriman identik dengan alamat tersimpan #'.$matched->id.'.';
        }

        return 'Snapshot berbeda dari alamat tersimpan #'.$matched->id.' pada: '.implode(', ', $differences).'.';
    }
}
