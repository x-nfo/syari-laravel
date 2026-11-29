<?php

namespace App\Filament\Resources\Inventory;

use App\Filament\Resources\Inventory\Pages\ListInventory;
use App\Filament\Resources\Inventory\Tables\InventoryTable;
use App\Models\ProductVariant;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class InventoryResource extends Resource
{
    protected static ?string $model = ProductVariant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Katalog';

    protected static ?string $navigationLabel = 'Manajemen Stok';

    protected static ?string $modelLabel = 'Stok SKU';

    protected static ?string $pluralModelLabel = 'Manajemen Stok';

    protected static ?string $slug = 'inventory';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $lowCount = ProductVariant::query()
            ->where('track_inventory', true)
            ->where('is_enabled', true)
            ->whereColumn('stock_on_hand', '<=', 'low_stock_threshold')
            ->count();

        return $lowCount > 0 ? (string) $lowCount : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return InventoryTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventory::route('/'),
        ];
    }
}
