<?php

namespace App\Filament\Resources\StockMovements\Tables;

use App\Enums\StockMovementType;
use App\Models\StockMovement;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockMovementsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['variant.product', 'user']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu (WIB)')
                    ->dateTime('d M Y H:i', 'Asia/Jakarta')
                    ->sortable(),
                TextColumn::make('variant.sku')
                    ->label('SKU')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('type')
                    ->label('Tipe Mutasi')
                    ->badge()
                    ->formatStateUsing(fn (StockMovementType $state): string => $state->label())
                    ->color(fn (StockMovementType $state): string => $state->color()),
                TextColumn::make('quantity_delta')
                    ->label('Perubahan')
                    ->badge()
                    ->formatStateUsing(static fn (int $state): string => $state > 0 ? "+{$state}" : (string) $state)
                    ->color(static fn (int $state): string => $state > 0 ? 'success' : 'danger'),
                TextColumn::make('stock_transition')
                    ->label('Stok (Sebelum → Sesudah)')
                    ->state(static fn (StockMovement $record): string => "{$record->stock_before} → {$record->stock_after}"),
                TextColumn::make('reason')
                    ->label('Keterangan / Referensi')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('user.name')
                    ->label('Oleh')
                    ->placeholder('Sistem / Guest'),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Tipe Mutasi')
                    ->options(collect(StockMovementType::cases())->mapWithKeys(
                        static fn (StockMovementType $type): array => [$type->value => $type->label()],
                    )->all()),
            ]);
    }
}
