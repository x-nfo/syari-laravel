<?php

namespace App\Filament\Resources\ProductReviews;

use App\Enums\ReviewState;
use App\Filament\Resources\ProductReviews\Pages\CreateProductReview;
use App\Filament\Resources\ProductReviews\Pages\EditProductReview;
use App\Filament\Resources\ProductReviews\Pages\ListProductReviews;
use App\Filament\Resources\ProductReviews\Schemas\ProductReviewForm;
use App\Filament\Resources\ProductReviews\Tables\ProductReviewsTable;
use App\Models\ProductReview;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Cache;
use UnitEnum;

class ProductReviewResource extends Resource
{
    protected static ?string $model = ProductReview::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = 'Pelanggan & Interaksi';

    protected static ?string $navigationLabel = 'Ulasan Produk';

    protected static ?string $modelLabel = 'Ulasan Produk';

    protected static ?string $pluralModelLabel = 'Ulasan Produk';

    protected static ?int $navigationSort = 2;

    public const string NAV_BADGE_CACHE_KEY = 'filament:nav_badge:product_reviews:pending';

    private const int NAV_BADGE_TTL_SECONDS = 120;

    public static function getNavigationBadge(): ?string
    {
        $pending = (int) Cache::remember(
            self::NAV_BADGE_CACHE_KEY,
            self::NAV_BADGE_TTL_SECONDS,
            static fn (): int => ProductReview::query()->where('state', ReviewState::Pending)->count(),
        );

        return $pending > 0 ? (string) $pending : null;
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
        return ProductReviewForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProductReviewsTable::configure($table);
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
            'index' => ListProductReviews::route('/'),
            'create' => CreateProductReview::route('/create'),
            'edit' => EditProductReview::route('/{record}/edit'),
        ];
    }
}
