<?php

namespace App\Filament\Resources\Facets\Tables;

use App\Models\Facet;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class FacetsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('code')
                    ->label('Kode')
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),
                TextColumn::make('name_id')
                    ->label('Nama (ID)')
                    ->state(static fn (Facet $record): string => (string) $record->getTranslation('name', 'id', false))
                    ->searchable()
                    ->wrap(),
                TextColumn::make('name_en')
                    ->label('Name (EN)')
                    ->state(static fn (Facet $record): string => (string) $record->getTranslation('name', 'en', false))
                    ->toggleable(),
                TextColumn::make('values_count')
                    ->label('Nilai')
                    ->counts('values')
                    ->badge(),
                IconColumn::make('is_private')
                    ->label('Internal')
                    ->boolean(),
                TextColumn::make('vendure_id')
                    ->label('Vendure ID')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_private')
                    ->label('Facet Internal'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
