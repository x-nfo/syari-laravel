<?php

namespace App\Filament\Resources\PromoBanners\Tables;

use App\Models\PromoBanner;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PromoBannersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('preview')
                    ->label('Gambar')
                    ->state(fn (PromoBanner $record): ?string => $record->resolvedImageUrl()),
                TextColumn::make('title')->searchable(),
                TextColumn::make('start_date')->dateTime('d M Y'),
                TextColumn::make('end_date')->dateTime('d M Y'),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }
}
