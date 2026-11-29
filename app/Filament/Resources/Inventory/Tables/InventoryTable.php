<?php

namespace App\Filament\Resources\Inventory\Tables;

use App\Enums\StockMovementType;
use App\Models\ProductVariant;
use App\Services\InventoryService;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class InventoryTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['product', 'featuredAsset', 'product.featuredAsset']))
            ->defaultSort('stock_on_hand')
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('Foto')
                    ->state(fn (ProductVariant $record): ?string => $record->imageUrl())
                    ->square(),
                TextColumn::make('sku')
                    ->label('SKU')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->weight('bold'),
                TextColumn::make('product_variant_label')
                    ->label('Produk / Varian')
                    ->state(static function (ProductVariant $record): string {
                        $productName = $record->product !== null
                            ? (string) ($record->product->getTranslation('name', 'en') ?: $record->product->getTranslation('name', 'id'))
                            : '-';
                        $variantName = (string) ($record->getTranslation('name', 'en') ?: $record->getTranslation('name', 'id'));

                        return $productName === $variantName ? $productName : "{$productName} — {$variantName}";
                    })
                    ->wrap(),
                TextColumn::make('stock_on_hand')
                    ->label('Stok Tersedia')
                    ->badge()
                    ->sortable()
                    ->formatStateUsing(static function (int $state, ProductVariant $record): string {
                        if (! $record->track_inventory) {
                            return 'Pre-Order / ∞';
                        }

                        return $state <= 0 ? 'Habis (0)' : "{$state} pcs";
                    })
                    ->color(static function (int $state, ProductVariant $record): string {
                        if (! $record->track_inventory) {
                            return 'info';
                        }

                        if ($state <= 0) {
                            return 'danger';
                        }

                        return $state <= $record->low_stock_threshold ? 'warning' : 'success';
                    }),
                TextColumn::make('low_stock_threshold')
                    ->label('Batas Menipis')
                    ->suffix(' pcs')
                    ->sortable()
                    ->toggleable(),
                IconColumn::make('track_inventory')
                    ->label('Lacak Stok')
                    ->boolean(),
                IconColumn::make('is_enabled')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('stock_status')
                    ->label('Status Stok')
                    ->options([
                        'out_of_stock' => 'Habis (0)',
                        'low_stock' => 'Stok Menipis (≤ batas)',
                        'in_stock' => 'Stok Aman',
                        'untracked' => 'Pre-Order / Tidak Dilacak',
                    ])
                    ->query(static function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        return match ($value) {
                            'out_of_stock' => $query->where('track_inventory', true)->where('stock_on_hand', '<=', 0),
                            'low_stock' => $query->where('track_inventory', true)
                                ->where('stock_on_hand', '>', 0)
                                ->whereColumn('stock_on_hand', '<=', 'low_stock_threshold'),
                            'in_stock' => $query->where('track_inventory', true)
                                ->whereColumn('stock_on_hand', '>', 'low_stock_threshold'),
                            'untracked' => $query->where('track_inventory', false),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                Action::make('restock')
                    ->label('+ Restock')
                    ->icon('heroicon-o-plus-circle')
                    ->color('success')
                    ->visible(fn (ProductVariant $record): bool => $record->track_inventory && Gate::allows('adjustStock', $record))
                    ->form([
                        TextInput::make('quantity')
                            ->label('Jumlah Tambah Stok')
                            ->numeric()
                            ->minValue(1)
                            ->default(10)
                            ->required(),
                        TextInput::make('reason')
                            ->label('Catatan / Sumber Restock')
                            ->default('Restock gudang')
                            ->maxLength(200)
                            ->required(),
                    ])
                    ->action(function (ProductVariant $record, array $data): void {
                        Gate::authorize('adjustStock', $record);

                        $qty = max(1, (int) ($data['quantity'] ?? 1));
                        $reason = trim((string) ($data['reason'] ?? 'Restock gudang'));

                        app(InventoryService::class)->adjust(
                            variant: $record,
                            delta: $qty,
                            type: StockMovementType::Restock,
                            reason: $reason,
                        );

                        Notification::make()
                            ->title("Stok {$record->sku} ditambah +{$qty} pcs")
                            ->success()
                            ->send();
                    }),

                Action::make('adjustStock')
                    ->label('Sesuaikan / Opname')
                    ->icon('heroicon-o-adjustments-horizontal')
                    ->color('gray')
                    ->visible(fn (ProductVariant $record): bool => Gate::allows('adjustStock', $record))
                    ->form(fn (ProductVariant $record): array => [
                        Toggle::make('track_inventory')
                            ->label('Lacak Stok (Matikan untuk Pre-Order / Unlimited)')
                            ->default($record->track_inventory),
                        TextInput::make('low_stock_threshold')
                            ->label('Batas Peringatan Stok Menipis')
                            ->numeric()
                            ->minValue(0)
                            ->default($record->low_stock_threshold)
                            ->required(),
                        Radio::make('mode')
                            ->label('Mode Perubahan Stok')
                            ->options([
                                'set' => "Set Stok Fisik / Opname (saat ini: {$record->stock_on_hand} pcs)",
                                'delta' => 'Tambah / Kurang Relatif (+/-)',
                            ])
                            ->default('set')
                            ->required(),
                        Select::make('movement_type')
                            ->label('Jenis Mutasi')
                            ->options([
                                StockMovementType::Adjustment->value => StockMovementType::Adjustment->label(),
                                StockMovementType::Restock->value => StockMovementType::Restock->label(),
                                StockMovementType::Return->value => StockMovementType::Return->label(),
                            ])
                            ->default(StockMovementType::Adjustment->value)
                            ->required(),
                        TextInput::make('amount')
                            ->label('Jumlah (isi angka negatif jika kurangi pada mode Relatif)')
                            ->numeric()
                            ->default($record->stock_on_hand)
                            ->required(),
                        TextInput::make('reason')
                            ->label('Alasan Penyesuaian')
                            ->placeholder('Contoh: Stock opname bulanan / barang cacat / retur')
                            ->maxLength(200)
                            ->required(),
                    ])
                    ->action(function (ProductVariant $record, array $data): void {
                        Gate::authorize('adjustStock', $record);

                        $record->update([
                            'track_inventory' => (bool) ($data['track_inventory'] ?? true),
                            'low_stock_threshold' => max(0, (int) ($data['low_stock_threshold'] ?? 5)),
                        ]);

                        $mode = (string) ($data['mode'] ?? 'set');
                        $amount = (int) ($data['amount'] ?? 0);
                        $reason = trim((string) ($data['reason'] ?? 'Penyesuaian stok'));
                        $type = StockMovementType::tryFrom((string) ($data['movement_type'] ?? '')) ?? StockMovementType::Adjustment;

                        try {
                            $inventory = app(InventoryService::class);
                            if ($mode === 'delta') {
                                $inventory->adjust($record, $amount, $type, $reason);
                            } else {
                                $inventory->setStock($record, max(0, $amount), $reason, type: $type);
                            }

                            Notification::make()
                                ->title("Stok {$record->sku} diperbarui & dicatat di Kartu Stok")
                                ->success()
                                ->send();
                        } catch (DomainException $e) {
                            Notification::make()
                                ->title('Gagal menyesuaikan stok')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ]);
    }
}
