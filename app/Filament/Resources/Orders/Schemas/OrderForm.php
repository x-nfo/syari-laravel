<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Enums\OrderState;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\TaxService;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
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
                                    $deadlineLabel = e((string) $record->formattedPaymentExpiresAt());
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

                Section::make('Pengiriman & Resi')
                    ->columns(2)
                    ->schema([
                        TextInput::make('shipping_courier')
                            ->label('Kurir'),
                        TextInput::make('shipping_service')
                            ->label('Layanan'),
                        TextInput::make('shipping_tracking_number')
                            ->label('Nomor Resi Pengiriman')
                            ->placeholder('Masukkan nomor resi...'),
                        Textarea::make('notes')
                            ->label('Catatan'),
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
}
