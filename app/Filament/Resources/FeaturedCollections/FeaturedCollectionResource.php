<?php

namespace App\Filament\Resources\FeaturedCollections;

use App\Filament\Resources\FeaturedCollections\Pages\CreateFeaturedCollection;
use App\Filament\Resources\FeaturedCollections\Pages\EditFeaturedCollection;
use App\Filament\Resources\FeaturedCollections\Pages\ListFeaturedCollections;
use App\Filament\Resources\FeaturedCollections\Schemas\FeaturedCollectionForm;
use App\Filament\Resources\FeaturedCollections\Tables\FeaturedCollectionsTable;
use App\Models\FeaturedCollection;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class FeaturedCollectionResource extends Resource
{
    protected static ?string $model = FeaturedCollection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = 'Tampilan & Konten';

    protected static ?string $navigationLabel = 'Koleksi Pilihan';

    protected static ?string $modelLabel = 'Koleksi Pilihan';

    protected static ?string $pluralModelLabel = 'Koleksi Pilihan';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return FeaturedCollectionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FeaturedCollectionsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['collection.featuredAsset']);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFeaturedCollections::route('/'),
            'create' => CreateFeaturedCollection::route('/create'),
            'edit' => EditFeaturedCollection::route('/{record}/edit'),
        ];
    }
}
