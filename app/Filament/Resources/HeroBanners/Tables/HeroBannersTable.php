<?php

namespace App\Filament\Resources\HeroBanners\Tables;

use App\Models\HeroBanner;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class HeroBannersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('preview')
                    ->label('Banner')
                    ->state(fn (HeroBanner $record): ?string => $record->desktopImageUrl()),
                TextColumn::make('headline')->searchable(),
                TextColumn::make('cta_link')->label('Link'),
                TextColumn::make('sort_order')->label('Urutan')->sortable(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }
}
