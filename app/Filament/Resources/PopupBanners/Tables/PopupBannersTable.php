<?php

namespace App\Filament\Resources\PopupBanners\Tables;

use App\Models\PopupBanner;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PopupBannersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('preview')
                    ->label('Gambar')
                    ->state(fn (PopupBanner $record): ?string => $record->resolvedImageUrl()),
                TextColumn::make('title')
                    ->label('Judul')
                    ->searchable()
                    ->weight('medium'),
                TextColumn::make('frequency')
                    ->label('Frekuensi')
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => match ($state) {
                        'once_per_session' => '1× / Sesi',
                        'once_per_day' => '1× / Hari',
                        'once_ever' => '1× Saja',
                        'always' => 'Selalu (Test)',
                        default => $state,
                    })
                    ->color(static fn (string $state): string => $state === 'always' ? 'warning' : 'info'),
                TextColumn::make('show_on_pages')
                    ->label('Target')
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => $state === 'home_only' ? 'Beranda' : 'Semua Storefront')
                    ->color('gray'),
                TextColumn::make('coupon_code')
                    ->label('Kupon')
                    ->badge()
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('delay')
                    ->label('Delay')
                    ->suffix(' dtk'),
                TextColumn::make('end_date')
                    ->label('Berakhir')
                    ->dateTime('d M Y H:i', 'Asia/Jakarta')
                    ->placeholder('Tanpa batas')
                    ->toggleable(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }
}
