<?php

namespace App\Filament\Resources\ColorSwatches;

use App\Filament\Resources\ColorSwatches\Pages\CreateColorSwatch;
use App\Filament\Resources\ColorSwatches\Pages\EditColorSwatch;
use App\Filament\Resources\ColorSwatches\Pages\ListColorSwatches;
use App\Filament\Resources\ColorSwatches\Schemas\ColorSwatchForm;
use App\Filament\Resources\ColorSwatches\Tables\ColorSwatchesTable;
use App\Models\ColorSwatch;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ColorSwatchResource extends Resource
{
    protected static ?string $model = ColorSwatch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static string|UnitEnum|null $navigationGroup = 'Katalog';

    protected static ?string $navigationLabel = 'Color Swatches';

    protected static ?string $modelLabel = 'Color Swatch';

    protected static ?string $pluralModelLabel = 'Color Swatches';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return ColorSwatchForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ColorSwatchesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListColorSwatches::route('/'),
            'create' => CreateColorSwatch::route('/create'),
            'edit' => EditColorSwatch::route('/{record}/edit'),
        ];
    }
}
