<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Enums\OrderState;
use App\Enums\UserRole;
use App\Filament\Resources\Orders\Actions\VerifyPaymentAction;
use App\Models\Order;
use App\Models\User;
use App\Services\CancelOrderAction;
use App\Services\OrderTransitionService;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['user', 'items']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')
                    ->label('Kode')
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),
                TextColumn::make('items_summary')
                    ->label('Produk')
                    ->state(static function (Order $record): string {
                        $items = $record->items;

                        if ($items->isEmpty()) {
                            return '-';
                        }

                        $first = $items->first();
                        $name = filled($first->product_name) ? $first->product_name : '-';
                        $summary = $name.' ×'.$first->quantity;
                        $remaining = $items->count() - 1;

                        return $remaining > 0 ? $summary.' (+'.$remaining.' item lain)' : $summary;
                    })
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('customer_name')
                    ->label('Pelanggan')
                    ->searchable(),
                TextColumn::make('customer_email')
                    ->label('Email')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('user.role')
                    ->label('Tipe Pembeli')
                    ->badge()
                    ->placeholder('Tamu')
                    ->formatStateUsing(static fn (mixed $state): string => $state === UserRole::Admin ? 'Staf' : 'Pelanggan')
                    ->color(static fn (mixed $state): string => $state === UserRole::Admin ? 'warning' : 'gray')
                    ->toggleable(),
                TextColumn::make('state')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (OrderState $state): string => $state->label())
                    ->color(fn (OrderState $state): string => $state->color()),
                TextColumn::make('grand_total')
                    ->label('Total')
                    ->formatStateUsing(fn (int $state): string => 'Rp '.number_format($state, 0, ',', '.'))
                    ->sortable(),
                IconColumn::make('payment_receipt_path')
                    ->label('Bukti')
                    ->boolean()
                    ->trueIcon('heroicon-o-document-check')
                    ->falseIcon('heroicon-o-minus'),
                TextColumn::make('shipping_address')
                    ->label('Tujuan')
                    ->state(static function (Order $record): string {
                        $address = $record->shipping_address;
                        $parts = array_filter([
                            $address['city'] ?? null,
                            $address['province'] ?? null,
                            $address['postal_code'] ?? $address['postalCode'] ?? null,
                        ], static fn (mixed $value): bool => filled($value));

                        return $parts === [] ? '-' : implode(', ', $parts);
                    })
                    ->toggleable(),
                TextColumn::make('shipping_courier')
                    ->label('Kurir')
                    ->formatStateUsing(static fn (?string $state, Order $record): string => trim(
                        strtoupper((string) $state).' '.($record->shipping_service ?? '')
                        .($record->shipping_etd ? ' ('.$record->shipping_etd.')' : ''),
                    )),
                TextColumn::make('shipping_total')
                    ->label('Ongkir')
                    ->formatStateUsing(static fn (int $state): string => 'Rp '.number_format($state, 0, ',', '.'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('shipping_tracking_number')
                    ->label('No. Resi')
                    ->copyable()
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('placed_at')
                    ->label('Tanggal')
                    ->dateTime('d M Y H:i', 'Asia/Jakarta')
                    ->sortable(),
                TextColumn::make('payment_expires_at')
                    ->label('Batas Bayar')
                    ->formatStateUsing(static function (mixed $state, Order $record): string {
                        if ($record->state !== OrderState::AwaitingPayment) {
                            return '-';
                        }

                        return $record->formattedPaymentExpiresAt('id') ?? '-';
                    })
                    ->color(static function (Order $record): ?string {
                        if ($record->state !== OrderState::AwaitingPayment) {
                            return null;
                        }

                        if ($record->isPaymentExpired()) {
                            return 'danger';
                        }

                        $deadline = $record->effectivePaymentExpiresAt();

                        return $deadline !== null && $deadline->lessThanOrEqualTo(now()->addHours(3))
                            ? 'warning'
                            : null;
                    })
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('state')
                    ->label('Status')
                    ->options(collect(OrderState::cases())->mapWithKeys(
                        fn (OrderState $state): array => [$state->value => $state->label()],
                    )->all()),
            ])
            ->recordActions([
                Action::make('verifyPayment')
                    ->label('Verifikasi Lunas')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->modalHeading(fn (Order $record): string => VerifyPaymentAction::modalHeading($record))
                    ->modalDescription(fn (Order $record): string => VerifyPaymentAction::modalDescription($record))
                    ->modalSubmitActionLabel('Verifikasi Lunas')
                    ->visible(fn (Order $record): bool => $record->state->canVerifyPayment() && Gate::allows('verifyPayment', $record))
                    ->form(fn (Order $record): array => VerifyPaymentAction::formSchema($record))
                    ->action(function (Order $record, array $data, mixed $livewire): void {
                        Gate::authorize('verifyPayment', $record);

                        try {
                            VerifyPaymentAction::execute($record, $data, self::currentAdmin());
                            self::refreshTableState($record, $livewire);

                            Notification::make()
                                ->title("Pembayaran #{$record->code} terverifikasi")
                                ->success()
                                ->send();
                        } catch (DomainException $e) {
                            Notification::make()
                                ->title($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('startProcessing')
                    ->label('Proses')
                    ->icon('heroicon-o-cube')
                    ->color('primary')
                    ->requiresConfirmation()
                    ->visible(fn (Order $record): bool => $record->state->canStartProcessing() && Gate::allows('process', $record))
                    ->action(function (Order $record, mixed $livewire): void {
                        Gate::authorize('process', $record);

                        try {
                            app(OrderTransitionService::class)->markProcessing($record, actor: self::currentAdmin());
                            self::refreshTableState($record, $livewire);

                            Notification::make()
                                ->title("Pesanan #{$record->code} sedang diproses")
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
                    ->label('Kirim')
                    ->icon('heroicon-o-truck')
                    ->color('primary')
                    ->visible(fn (Order $record): bool => $record->state->canShip() && Gate::allows('ship', $record))
                    ->form(fn (Order $record): array => [
                        TextInput::make('shipping_tracking_number')
                            ->label('Nomor Resi Pengiriman')
                            ->default($record->shipping_tracking_number)
                            ->required()
                            ->maxLength(120),
                    ])
                    ->action(function (Order $record, array $data, mixed $livewire): void {
                        Gate::authorize('ship', $record);

                        try {
                            app(OrderTransitionService::class)->markShipped(
                                order: $record,
                                trackingNumber: (string) $data['shipping_tracking_number'],
                                actor: self::currentAdmin(),
                            );
                            self::refreshTableState($record, $livewire);

                            Notification::make()
                                ->title("Pesanan #{$record->code} dikirim & email resi terkirim")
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
                    ->label('Selesai')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Order $record): bool => $record->state->canMarkDelivered() && Gate::allows('deliver', $record))
                    ->action(function (Order $record, mixed $livewire): void {
                        Gate::authorize('deliver', $record);

                        try {
                            app(OrderTransitionService::class)->markDelivered(
                                order: $record,
                                actor: self::currentAdmin(),
                                byAdmin: true,
                            );
                            self::refreshTableState($record, $livewire);

                            Notification::make()
                                ->title("Pesanan #{$record->code} selesai")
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
                    ->label('Batalkan')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Order $record): bool => $record->state->canBeCancelledByAdmin() && Gate::allows('cancel', $record))
                    ->form([
                        Textarea::make('reason')
                            ->label('Alasan Pembatalan')
                            ->default('Dibatalkan oleh admin')
                            ->required()
                            ->maxLength(255),
                    ])
                    ->action(function (Order $record, array $data, mixed $livewire): void {
                        Gate::authorize('cancel', $record);

                        try {
                            app(CancelOrderAction::class)->execute(
                                order: $record,
                                actor: self::currentAdmin(),
                                reason: (string) $data['reason'],
                                byAdmin: true,
                            );
                            self::refreshTableState($record, $livewire);

                            Notification::make()
                                ->title("Pesanan #{$record->code} dibatalkan & stok dikembalikan")
                                ->warning()
                                ->send();
                        } catch (DomainException $e) {
                            Notification::make()
                                ->title($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                EditAction::make(),
            ]);
    }

    /**
     * Refresh the row model and flush Livewire's cached table records
     * without resetting active filters, search, or pagination.
     */
    private static function refreshTableState(Order $record, mixed $livewire): void
    {
        $record->refresh();

        if (is_object($livewire) && method_exists($livewire, 'flushCachedTableRecords')) {
            $livewire->flushCachedTableRecords();
        }
    }

    private static function currentAdmin(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
