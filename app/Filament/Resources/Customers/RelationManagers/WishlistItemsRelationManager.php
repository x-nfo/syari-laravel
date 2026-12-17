<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Enums\PermissionName;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Wishlists\Tables\WishlistsTable;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\WishlistItem;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Gate;

class WishlistItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'wishlistItems';

    protected static ?string $title = 'Wishlist';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $actor = auth()->user();

        return $actor instanceof User && $actor->hasPermission(PermissionName::CustomersView);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with([
                'variant' => static function ($variantQuery): void {
                    /** @var BelongsTo<ProductVariant, WishlistItem> $variantQuery */
                    $variantQuery->withTrashed()->with([
                        'imageAsset',
                        'featuredAsset',
                        'assets',
                        'product' => static function ($productQuery): void {
                            /** @var BelongsTo<Product, ProductVariant> $productQuery */
                            $productQuery->withTrashed()->with([
                                'imageAsset',
                                'featuredAsset',
                            ]);
                        },
                    ]);
                },
            ]))
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('Foto')
                    ->state(static fn (WishlistItem $record): ?string => $record->variant?->imageUrl())
                    ->square(),
                TextColumn::make('product_label')
                    ->label('Produk / Varian')
                    ->weight('bold')
                    ->state(static fn (WishlistItem $record): string => WishlistsTable::formatProductVariantLabel($record))
                    ->description(static fn (WishlistItem $record): string => $record->variant?->sku ? "SKU: {$record->variant->sku}" : '-')
                    ->url(static function (WishlistItem $record): ?string {
                        $product = $record->variant?->product;

                        if ($product === null || $product->trashed() || ! Gate::allows('update', $product)) {
                            return null;
                        }

                        return ProductResource::getUrl('edit', ['record' => $product]);
                    })
                    ->wrap(),
                TextColumn::make('price')
                    ->label('Harga')
                    ->state(static fn (WishlistItem $record): ?int => $record->variant?->price)
                    ->formatStateUsing(static fn (?int $state): string => $state !== null ? 'Rp '.number_format($state, 0, ',', '.') : '-'),
                TextColumn::make('stock_status')
                    ->label('Stok')
                    ->badge()
                    ->state(static fn (WishlistItem $record): string => WishlistsTable::formatStockLabel($record))
                    ->color(static fn (WishlistItem $record): string => WishlistsTable::resolveStockColor($record)),
                TextColumn::make('created_at')
                    ->label('Disimpan')
                    ->dateTime('d M Y H:i', 'Asia/Jakarta')
                    ->sortable(),
            ])
            ->paginated([10, 25]);
    }
}
