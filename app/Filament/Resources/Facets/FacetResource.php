<?php

namespace App\Filament\Resources\Facets;

use App\Filament\Resources\Facets\Pages\CreateFacet;
use App\Filament\Resources\Facets\Pages\EditFacet;
use App\Filament\Resources\Facets\Pages\ListFacets;
use App\Filament\Resources\Facets\RelationManagers\FacetValuesRelationManager;
use App\Filament\Resources\Facets\Schemas\FacetForm;
use App\Filament\Resources\Facets\Tables\FacetsTable;
use App\Models\Facet;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class FacetResource extends Resource
{
    protected static ?string $model = Facet::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFunnel;

    protected static string|UnitEnum|null $navigationGroup = 'Katalog';

    protected static ?string $navigationLabel = 'Facet & Filter';

    protected static ?string $modelLabel = 'Facet';

    protected static ?string $pluralModelLabel = 'Facet & Filter';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return FacetForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FacetsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            FacetValuesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFacets::route('/'),
            'create' => CreateFacet::route('/create'),
            'edit' => EditFacet::route('/{record}/edit'),
        ];
    }
}
