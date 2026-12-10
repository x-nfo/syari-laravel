<?php

namespace App\Filament\Resources\FeaturedCollections\Schemas;

use App\Models\Collection;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class FeaturedCollectionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('collection_id')
                ->label('Koleksi')
                ->relationship('collection', 'slug')
                ->getOptionLabelFromRecordUsing(static function (Collection $record): string {
                    $name = (string) ($record->getTranslation('name', 'id') ?: $record->slug);
                    $status = $record->is_active ? '' : ' [Nonaktif]';

                    return "{$name} ({$record->slug}){$status}";
                })
                ->searchable()
                ->preload()
                ->required()
                ->unique(ignoreRecord: true)
                ->helperText('Hanya koleksi yang berstatus Aktif yang akan tampil di beranda storefront.')
                ->columnSpanFull(),
            TextInput::make('sort_order')
                ->label('Urutan')
                ->numeric()
                ->default(0)
                ->required(),
            Toggle::make('is_active')
                ->label('Aktif')
                ->default(true)
                ->helperText('Nonaktifkan untuk menyembunyikan koleksi pilihan dari beranda tanpa menghapusnya.'),
        ]);
    }
}
