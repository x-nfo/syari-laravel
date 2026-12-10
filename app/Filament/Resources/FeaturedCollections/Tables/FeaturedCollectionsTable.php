<?php

namespace App\Filament\Resources\FeaturedCollections\Tables;

use App\Models\FeaturedCollection;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FeaturedCollectionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('Foto')
                    ->state(static fn (FeaturedCollection $record): ?string => $record->collection?->imageUrl())
                    ->square(),
                TextColumn::make('collection_name')
                    ->label('Nama Koleksi')
                    ->state(static fn (FeaturedCollection $record): string => (string) ($record->collection?->getTranslation('name', 'id') ?: $record->collection?->slug ?: '-')),
                TextColumn::make('collection.slug')
                    ->label('Slug')
                    ->searchable()
                    ->copyable(),
                IconColumn::make('collection.is_active')
                    ->label('Koleksi Aktif')
                    ->boolean()
                    ->tooltip(static fn (FeaturedCollection $record): string => $record->collection?->is_active
                        ? 'Koleksi induk aktif'
                        : 'Koleksi induk nonaktif — tidak akan tampil di storefront'),
                TextColumn::make('sort_order')
                    ->label('Urutan')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status Pilihan')
                    ->trueLabel('Aktif')
                    ->falseLabel('Nonaktif'),
                TernaryFilter::make('collection_active')
                    ->label('Status Koleksi Induk')
                    ->trueLabel('Koleksi Aktif')
                    ->falseLabel('Koleksi Nonaktif')
                    ->queries(
                        true: static fn (Builder $query): Builder => $query->whereHas('collection', static fn (Builder $q): Builder => $q->where('is_active', true)),
                        false: static fn (Builder $query): Builder => $query->whereHas('collection', static fn (Builder $q): Builder => $q->where('is_active', false)),
                    ),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
