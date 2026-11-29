<?php

namespace App\Filament\Resources\Promotions\Tables;

use App\Enums\PromotionType;
use App\Models\Promotion;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PromotionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')
                    ->label('Kode / Mode')
                    ->badge()
                    ->state(static fn (Promotion $record): string => $record->is_flash_sale
                        ? '⚡ '.strtoupper($record->flashSaleLabel())
                        : ($record->isAutomatic() ? 'OTOMATIS' : (string) $record->code))
                    ->color(static fn (Promotion $record): string => $record->is_flash_sale
                        ? 'danger'
                        : ($record->isAutomatic() ? 'info' : 'primary'))
                    ->searchable()
                    ->copyable(static fn (Promotion $record): bool => ! $record->isAutomatic()),
                TextColumn::make('name')
                    ->label('Nama Promo')
                    ->searchable()
                    ->weight('medium'),
                TextColumn::make('type')
                    ->label('Tipe')
                    ->badge()
                    ->formatStateUsing(fn (PromotionType $state): string => $state->shortLabel())
                    ->color(fn (PromotionType $state): string => $state->color()),
                TextColumn::make('discount_display')
                    ->label('Nilai Diskon')
                    ->state(static fn (Promotion $record): string => $record->formattedValue()),
                TextColumn::make('combination_summary')
                    ->label('Kombinasi')
                    ->badge()
                    ->state(static fn (Promotion $record): string => $record->combinationSummary())
                    ->color(static fn (Promotion $record): string => $record->combinationSummary() === 'Eksklusif' ? 'gray' : 'success')
                    ->toggleable(),
                TextColumn::make('usage_quota')
                    ->label('Kuota Dipakai')
                    ->state(static fn (Promotion $record): string => $record->usage_limit !== null
                        ? "{$record->usage_count} / {$record->usage_limit}"
                        : "{$record->usage_count} / ∞"),
                TextColumn::make('per_customer_limit')
                    ->label('Batas / Pelanggan')
                    ->formatStateUsing(static fn (?int $state): string => $state !== null ? "{$state}×" : '∞')
                    ->toggleable(),
                TextColumn::make('ends_at')
                    ->label('Berakhir')
                    ->dateTime('d M Y H:i', 'Asia/Jakarta')
                    ->placeholder('Tanpa batas'),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('mode')
                    ->label('Mode Promo')
                    ->options([
                        'flash_sale' => 'Flash Sale',
                        'coupon' => 'Memakai Kode Kupon',
                        'automatic' => 'Promo Otomatis (Tanpa Kode)',
                    ])
                    ->query(static fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'flash_sale' => $query->where('is_flash_sale', true),
                        'coupon' => $query->whereNotNull('code'),
                        'automatic' => $query->whereNull('code'),
                        default => $query,
                    }),
                SelectFilter::make('type')
                    ->label('Tipe Diskon')
                    ->options(collect(PromotionType::cases())->mapWithKeys(
                        static fn (PromotionType $type): array => [$type->value => $type->shortLabel()],
                    )->all()),
            ])
            ->recordActions([EditAction::make()]);
    }
}
