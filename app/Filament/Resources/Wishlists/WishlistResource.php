<?php

namespace App\Filament\Resources\Wishlists;

use App\Filament\Resources\Wishlists\Pages\ListWishlists;
use App\Filament\Resources\Wishlists\Tables\WishlistsTable;
use App\Models\WishlistItem;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class WishlistResource extends Resource
{
    protected static ?string $model = WishlistItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    protected static string|UnitEnum|null $navigationGroup = 'Pelanggan & Interaksi';

    protected static ?string $navigationLabel = 'Wishlist';

    protected static ?string $modelLabel = 'Wishlist Pelanggan';

    protected static ?string $pluralModelLabel = 'Wishlist Pelanggan';

    protected static ?string $slug = 'wishlists';

    protected static ?int $navigationSort = 4;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return WishlistsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWishlists::route('/'),
        ];
    }
}
