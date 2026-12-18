<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Data\ShippingQuoteResult;
use App\Filament\Resources\Orders\Actions\VerifyPaymentAction;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Schemas\OrderForm;
use App\Models\Address;
use App\Models\Order;
use App\Models\User;
use App\Services\CancelOrderAction;
use App\Services\OrderTransitionService;
use App\Services\RajaOngkirService;
use App\Services\TaxService;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    /**
     * Never allow raw state tampering via the edit form payload.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $order = $this->getRecord();

        if ($order instanceof Order && array_key_exists('buyer_address_id', $data)) {
            $addressId = $data['buyer_address_id'];
            unset($data['buyer_address_id']);

            // Only apply a saved address that belongs to this order's buyer account.
            if (filled($addressId) && $order->user_id !== null && $order->user?->isCustomer()) {
                $address = Address::query()
                    ->whereKey($addressId)
                    ->where('user_id', $order->user_id)
                    ->first();

                if ($address !== null) {
                    $data['shipping_address'] = OrderForm::addressSnapshot($address);
                }
            }
        }

        unset($data['state'], $data['payment_expires_at'], $data['payment_reminder_sent_at']);

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('verifyPayment')
                ->label('Verifikasi Lunas')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->modalHeading(fn (): string => $this->record instanceof Order ? VerifyPaymentAction::modalHeading($this->record) : 'Verifikasi Lunas')
                ->modalDescription(fn (): string => $this->record instanceof Order ? VerifyPaymentAction::modalDescription($this->record) : '')
                ->modalSubmitActionLabel('Verifikasi Lunas')
                ->visible(fn (): bool => $this->record instanceof Order && $this->record->state->canVerifyPayment() && Gate::allows('verifyPayment', $this->record))
                ->form(fn (): array => $this->record instanceof Order ? VerifyPaymentAction::formSchema($this->record) : [])
                ->action(function (array $data): void {
                    /** @var Order $order */
                    $order = $this->getRecord();
                    Gate::authorize('verifyPayment', $order);

                    try {
                        VerifyPaymentAction::execute($order, $data, $this->currentAdmin());
                        $this->syncRecordState($order, [
                            'state',
                            'paid_at',
                            'payment_rejection_reason',
                            'payment_receipt_path',
                            'payment_receipt_disk',
                            'payment_receipt_uploaded_at',
                        ]);

                        Notification::make()
                            ->title("Pembayaran #{$order->code} terverifikasi")
                            ->success()
                            ->send();
                    } catch (DomainException $e) {
                        Notification::make()
                            ->title($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Action::make('extendPaymentDeadline')
                ->label('Perpanjang Batas Bayar')
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->modalDescription('Memperpanjang jatuh tempo pembayaran pesanan ini agar tidak dibatalkan otomatis oleh sistem. Perubahan dicatat pada riwayat status.')
                ->visible(fn (): bool => $this->record instanceof Order && $this->record->canExtendPaymentDeadline() && Gate::allows('update', $this->record))
                ->form([
                    TextInput::make('additional_hours')
                        ->label('Tambahan Waktu (Jam)')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(168)
                        ->default(24)
                        ->suffix('jam')
                        ->required(),
                    Textarea::make('note')
                        ->label('Catatan (Opsional)')
                        ->placeholder('Contoh: Pelanggan konfirmasi via WhatsApp akan transfer malam ini.')
                        ->maxLength(255),
                ])
                ->action(function (array $data): void {
                    /** @var Order $order */
                    $order = $this->getRecord();
                    Gate::authorize('update', $order);

                    try {
                        $updated = app(OrderTransitionService::class)->extendPaymentDeadline(
                            order: $order,
                            additionalHours: (int) $data['additional_hours'],
                            actor: $this->currentAdmin(),
                            note: isset($data['note']) ? (string) $data['note'] : null,
                        );
                        $this->syncRecordState($order, ['payment_expires_at', 'payment_reminder_sent_at']);

                        Notification::make()
                            ->title("Batas bayar #{$order->code} diperpanjang s.d. {$updated->formattedPaymentExpiresAt('id')}")
                            ->success()
                            ->send();
                    } catch (DomainException $e) {
                        Notification::make()
                            ->title($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Action::make('rejectReceipt')
                ->label('Tolak Bukti Transfer')
                ->icon('heroicon-o-exclamation-triangle')
                ->color('warning')
                ->visible(fn (): bool => $this->record instanceof Order && $this->record->state->canRejectReceipt() && Gate::allows('rejectReceipt', $this->record))
                ->form(fn (): array => [
                    Textarea::make('reason')
                        ->label('Alasan Penolakan')
                        ->placeholder('Contoh: Nominal transfer tidak sesuai atau gambar bukti tidak terbaca.')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('extension_hours')
                        ->label('Batas Waktu Unggah Ulang (Jam)')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(168)
                        ->default(OrderTransitionService::defaultRejectionExtensionHours())
                        ->suffix('jam')
                        ->helperText('Batas waktu pembayaran diperpanjang otomatis minimal sekian jam dari sekarang agar pesanan tidak langsung kedaluwarsa.')
                        ->required(),
                ])
                ->action(function (array $data): void {
                    /** @var Order $order */
                    $order = $this->getRecord();
                    Gate::authorize('rejectReceipt', $order);

                    try {
                        $updated = app(OrderTransitionService::class)->rejectPaymentReceipt(
                            order: $order,
                            reason: (string) $data['reason'],
                            actor: $this->currentAdmin(),
                            extensionHours: isset($data['extension_hours']) ? (int) $data['extension_hours'] : null,
                        );
                        $this->syncRecordState($order, ['state', 'payment_receipt_path', 'payment_rejection_reason', 'payment_expires_at', 'payment_reminder_sent_at']);

                        Notification::make()
                            ->title("Bukti transfer #{$order->code} ditolak — batas unggah ulang s.d. {$updated->formattedPaymentExpiresAt('id')}")
                            ->warning()
                            ->send();
                    } catch (DomainException $e) {
                        Notification::make()
                            ->title($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Action::make('startProcessing')
                ->label('Mulai Proses / Kemas')
                ->icon('heroicon-o-cube')
                ->color('primary')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->record instanceof Order && $this->record->state->canStartProcessing() && Gate::allows('process', $this->record))
                ->action(function (): void {
                    /** @var Order $order */
                    $order = $this->getRecord();
                    Gate::authorize('process', $order);

                    try {
                        app(OrderTransitionService::class)->markProcessing($order, actor: $this->currentAdmin());
                        $this->syncRecordState($order, ['state', 'processing_at']);

                        Notification::make()
                            ->title("Pesanan #{$order->code} sedang diproses")
                            ->success()
                            ->send();
                    } catch (DomainException $e) {
                        Notification::make()
                            ->title($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Action::make('markShipped')
                ->label('Kirim & Input Resi')
                ->icon('heroicon-o-truck')
                ->color('primary')
                ->visible(fn (): bool => $this->record instanceof Order && $this->record->state->canShip() && Gate::allows('ship', $this->record))
                ->form(fn (): array => [
                    TextInput::make('shipping_tracking_number')
                        ->label('Nomor Resi Pengiriman')
                        ->default($this->record instanceof Order ? $this->record->shipping_tracking_number : null)
                        ->required()
                        ->maxLength(120),
                    TextInput::make('shipping_courier')
                        ->label('Kurir')
                        ->default($this->record instanceof Order ? $this->record->shipping_courier : null)
                        ->maxLength(64),
                    TextInput::make('shipping_service')
                        ->label('Layanan')
                        ->default($this->record instanceof Order ? $this->record->shipping_service : null)
                        ->maxLength(64),
                ])
                ->action(function (array $data): void {
                    /** @var Order $order */
                    $order = $this->getRecord();
                    Gate::authorize('ship', $order);

                    try {
                        app(OrderTransitionService::class)->markShipped(
                            order: $order,
                            trackingNumber: (string) $data['shipping_tracking_number'],
                            courier: isset($data['shipping_courier']) ? (string) $data['shipping_courier'] : null,
                            service: isset($data['shipping_service']) ? (string) $data['shipping_service'] : null,
                            actor: $this->currentAdmin(),
                        );
                        $this->syncRecordState($order, ['state', 'shipping_tracking_number', 'shipping_courier', 'shipping_service', 'shipped_at']);

                        Notification::make()
                            ->title("Pesanan #{$order->code} ditandai dikirim & email resi terkirim")
                            ->success()
                            ->send();
                    } catch (DomainException $e) {
                        Notification::make()
                            ->title($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Action::make('markDelivered')
                ->label('Tandai Selesai')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription('Pesanan akan ditandai selesai (Diterima) dan pelanggan dapat memberikan ulasan produk.')
                ->visible(fn (): bool => $this->record instanceof Order && $this->record->state->canMarkDelivered() && Gate::allows('deliver', $this->record))
                ->action(function (): void {
                    /** @var Order $order */
                    $order = $this->getRecord();
                    Gate::authorize('deliver', $order);

                    try {
                        app(OrderTransitionService::class)->markDelivered(
                            order: $order,
                            actor: $this->currentAdmin(),
                            byAdmin: true,
                        );
                        $this->syncRecordState($order, ['state', 'delivered_at']);

                        Notification::make()
                            ->title("Pesanan #{$order->code} ditandai selesai")
                            ->success()
                            ->send();
                    } catch (DomainException $e) {
                        Notification::make()
                            ->title($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Action::make('markRefunded')
                ->label('Tandai Dana Dikembalikan')
                ->icon('heroicon-o-banknotes')
                ->color('gray')
                ->visible(fn (): bool => $this->record instanceof Order && $this->record->canBeRefunded() && Gate::allows('refund', $this->record))
                ->form([
                    Textarea::make('note')
                        ->label('Catatan / Referensi Transfer Refund')
                        ->placeholder('Contoh: Refund via BSI ref #TRF123456')
                        ->maxLength(255),
                ])
                ->action(function (array $data): void {
                    /** @var Order $order */
                    $order = $this->getRecord();
                    Gate::authorize('refund', $order);

                    try {
                        app(OrderTransitionService::class)->markRefunded(
                            order: $order,
                            actor: $this->currentAdmin(),
                            note: isset($data['note']) ? (string) $data['note'] : null,
                        );
                        $this->syncRecordState($order, ['state', 'refunded_at']);

                        Notification::make()
                            ->title("Dana pesanan #{$order->code} ditandai sudah dikembalikan")
                            ->success()
                            ->send();
                    } catch (DomainException $e) {
                        Notification::make()
                            ->title($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Action::make('cancelOrder')
                ->label('Batalkan Pesanan')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->modalDescription('Pesanan akan dibatalkan dan seluruh stok varian akan otomatis dikembalikan ke gudang serta dicatat di Kartu Stok.')
                ->visible(fn (): bool => $this->record instanceof Order && $this->record->state->canBeCancelledByAdmin() && Gate::allows('cancel', $this->record))
                ->form([
                    Textarea::make('reason')
                        ->label('Alasan Pembatalan')
                        ->default('Dibatalkan oleh admin')
                        ->required()
                        ->maxLength(255),
                ])
                ->action(function (array $data): void {
                    /** @var Order $order */
                    $order = $this->getRecord();
                    Gate::authorize('cancel', $order);

                    try {
                        app(CancelOrderAction::class)->execute(
                            order: $order,
                            actor: $this->currentAdmin(),
                            reason: (string) $data['reason'],
                            byAdmin: true,
                        );
                        $this->syncRecordState($order, ['state', 'cancelled_at', 'cancel_reason']);

                        Notification::make()
                            ->title("Pesanan #{$order->code} dibatalkan & stok dikembalikan")
                            ->warning()
                            ->send();
                    } catch (DomainException $e) {
                        Notification::make()
                            ->title($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Action::make('recalculateShipping')
                ->label('Hitung Ulang Ongkir')
                ->icon(Heroicon::OutlinedTruck)
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Hitung Ulang Ongkos Kirim Order')
                ->modalDescription('Sistem akan mengecek tarif terbaru berdasarkan alamat tujuan dan total berat item order.')
                ->visible(fn (): bool => $this->record instanceof Order && Gate::allows('update', $this->record))
                ->action(function (): void {
                    /** @var Order $order */
                    $order = $this->getRecord();
                    Gate::authorize('update', $order);

                    $address = $order->shipping_address;
                    $destinationId = (int) ($address['rajaongkir_destination_id'] ?? $address['destination_id'] ?? 0);

                    if ($destinationId <= 0) {
                        Notification::make()
                            ->title('Tujuan Pengiriman Belum Lengkap')
                            ->body('Order ini belum memiliki ID kecamatan/kota tujuan untuk menghitung ongkos kirim.')
                            ->danger()
                            ->send();

                        return;
                    }

                    $order->loadMissing('items.variant.product');
                    $weightGrams = 0;
                    foreach ($order->items as $item) {
                        if ($item->variant !== null) {
                            $weightGrams += $item->variant->effectiveWeight() * $item->quantity;
                        }
                    }

                    if ($weightGrams <= 0) {
                        Notification::make()
                            ->title('Berat Order Tidak Valid')
                            ->body('Total berat item order bernilai 0 gram. Periksa data berat produk atau varian terlebih dahulu.')
                            ->danger()
                            ->send();

                        return;
                    }

                    $quote = app(RajaOngkirService::class)->quoteAllCouriers($destinationId, $weightGrams);

                    if ($quote->isError()) {
                        Notification::make()
                            ->title('Gagal Menghitung Ongkos Kirim')
                            ->body($quote->userMessage ?? 'Terjadi gangguan pada layanan ekspedisi.')
                            ->danger()
                            ->send();

                        return;
                    }

                    if ($quote->isEmpty()) {
                        Notification::make()
                            ->title('Layanan Kurir Tidak Tersedia')
                            ->body($quote->userMessage ?? 'Tidak ada layanan kurir untuk rute tujuan order ini.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $matched = collect($quote->options)->first(function (array $option) use ($order): bool {
                        return $option['courier_code'] === strtolower((string) $order->shipping_courier)
                            && $option['service'] === (string) $order->shipping_service;
                    }) ?? $quote->options[0];

                    $tax = app(TaxService::class)->calculate(
                        subtotal: (int) $order->subtotal,
                        productDiscount: 0,
                        orderDiscount: (int) $order->discount_total,
                        shippingTotal: $matched['cost'],
                        shippingDiscount: 0,
                    );

                    $order->update([
                        'shipping_courier' => $matched['courier_code'],
                        'shipping_service' => $matched['service'],
                        'shipping_etd' => $matched['etd'],
                        'shipping_total' => $matched['cost'],
                        'tax_total' => $tax['tax_total'],
                        'grand_total' => $tax['grand_total'],
                    ]);

                    $this->syncRecordState($order, [
                        'shipping_courier',
                        'shipping_service',
                        'shipping_etd',
                        'shipping_total',
                        'tax_total',
                        'grand_total',
                    ]);

                    $formattedCost = number_format($matched['cost'], 0, ',', '.');

                    if ($quote->status === ShippingQuoteResult::STATUS_STALE_FALLBACK) {
                        Notification::make()
                            ->title('Ongkir Diperbarui (Data Cache Cadangan)')
                            ->body("Layanan ekspedisi sedang gangguan. Tarif {$matched['courier_name']} {$matched['service']} (Rp {$formattedCost}) diambil dari cache lama.")
                            ->warning()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Ongkos Kirim Berhasil Diperbarui')
                        ->body("Menggunakan {$matched['courier_name']} {$matched['service']} sebesar Rp {$formattedCost}.")
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * Refresh the in-memory Eloquent record and sync affected form fields
     * so header action visibility and status placeholders re-evaluate immediately.
     *
     * @param  array<int, string>  $formFields
     */
    private function syncRecordState(Order $order, array $formFields = []): void
    {
        $order->refresh();
        $this->refreshFormData($formFields);
    }

    private function currentAdmin(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
