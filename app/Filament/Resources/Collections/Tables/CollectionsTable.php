<?php

namespace App\Filament\Resources\Collections\Tables;

use App\Models\Collection;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CollectionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('Foto')
                    ->state(fn (Collection $record): ?string => $record->imageUrl())
                    ->square(),
                TextColumn::make('slug')->searchable()->sortable(),
                TextColumn::make('name_id')
                    ->label('Nama (ID)')
                    ->state(fn (Collection $record): string => (string) $record->getTranslation('name', 'id')),
                TextColumn::make('sort_order')->label('Urutan')->sortable(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }
}
