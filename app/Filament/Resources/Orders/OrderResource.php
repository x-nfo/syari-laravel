<?php

namespace App\Filament\Resources\Orders;

use App\Enums\OrderState;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Schemas\OrderForm;
use App\Filament\Resources\Orders\Tables\OrdersTable;
use App\Models\Order;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?string $navigationLabel = 'Pesanan';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public const string NAV_BADGE_CACHE_KEY = 'filament:nav_badge:orders:payment_submitted';

    private const int NAV_BADGE_TTL_SECONDS = 120;

    public static function getNavigationBadge(): ?string
    {
        $pendingCount = (int) Cache::remember(
            self::NAV_BADGE_CACHE_KEY,
            self::NAV_BADGE_TTL_SECONDS,
            static fn (): int => Order::query()
                ->where('state', OrderState::PaymentSubmitted)
                ->count(),
        );

        return $pendingCount > 0 ? (string) $pendingCount : null;
    }

    public static function clearNavigationBadgeCache(): void
    {
        Cache::forget(self::NAV_BADGE_CACHE_KEY);
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return OrderForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OrdersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'edit' => EditOrder::route('/{record}/edit'),
        ];
    }
}
