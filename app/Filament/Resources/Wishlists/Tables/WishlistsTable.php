<?php

namespace App\Filament\Resources\Wishlists\Tables;

use App\Enums\UserRole;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\WishlistItem;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Gate;

class WishlistsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with([
                'user',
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
                    ->state(static fn (WishlistItem $record): string => self::formatProductVariantLabel($record))
                    ->description(static fn (WishlistItem $record): string => $record->variant?->sku ? "SKU: {$record->variant->sku}" : '-')
                    ->url(static function (WishlistItem $record): ?string {
                        $product = $record->variant?->product;

                        if ($product === null || $product->trashed() || ! Gate::allows('update', $product)) {
                            return null;
                        }

                        return ProductResource::getUrl('edit', ['record' => $product]);
                    })
                    ->searchable(query: static function (Builder $query, string $search): Builder {
                        return $query->whereHas('variant', static function (Builder $variantQuery) use ($search): void {
                            /** @var Builder<ProductVariant> $variantQuery */
                            $variantQuery->withTrashed()->where(static function (Builder $inner) use ($search): void {
                                $inner->where('sku', 'like', "%{$search}%")
                                    ->orWhere('name', 'like', "%{$search}%")
                                    ->orWhereHas('product', static function (Builder $productQuery) use ($search): void {
                                        /** @var Builder<Product> $productQuery */
                                        $productQuery->withTrashed()
                                            ->where('name', 'like', "%{$search}%")
                                            ->orWhere('slug', 'like', "%{$search}%");
                                    });
                            });
                        });
                    })
                    ->wrap(),
                TextColumn::make('price')
                    ->label('Harga')
                    ->state(static fn (WishlistItem $record): ?int => $record->variant?->price)
                    ->formatStateUsing(static fn (?int $state): string => $state !== null ? 'Rp '.number_format($state, 0, ',', '.') : '-'),
                TextColumn::make('stock_status')
                    ->label('Stok')
                    ->badge()
                    ->state(static fn (WishlistItem $record): string => self::formatStockLabel($record))
                    ->color(static fn (WishlistItem $record): string => self::resolveStockColor($record)),
                TextColumn::make('customer')
                    ->label('Pelanggan')
                    ->weight('bold')
                    ->state(static fn (WishlistItem $record): string => $record->user->name ?? '-')
                    ->description(static fn (WishlistItem $record): string => $record->user->email ?? '-')
                    ->url(static function (WishlistItem $record): ?string {
                        $customer = $record->user;

                        if ($customer === null || $customer->role !== UserRole::Customer) {
                            return null;
                        }

                        return CustomerResource::getUrl('view', ['record' => $customer->id]);
                    })
                    ->searchable(query: static function (Builder $query, string $search): Builder {
                        return $query->whereHas('user', static function (Builder $userQuery) use ($search): void {
                            $userQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                    }),
                TextColumn::make('created_at')
                    ->label('Disimpan')
                    ->dateTime('d M Y H:i', 'Asia/Jakarta')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('stock_status')
                    ->label('Status Stok')
                    ->options([
                        'out_of_stock' => 'Habis (0)',
                        'low_stock' => 'Stok Menipis (≤ batas)',
                        'in_stock' => 'Stok Aman',
                        'untracked' => 'Pre-Order / Tidak Dilacak',
                    ])
                    ->query(static function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        return match ($value) {
                            'out_of_stock' => $query->whereHas(
                                'variant',
                                static fn (Builder $q): Builder => $q->where('track_inventory', true)->where('stock_on_hand', '<=', 0),
                            ),
                            'low_stock' => $query->whereHas(
                                'variant',
                                static fn (Builder $q): Builder => $q->where('track_inventory', true)
                                    ->where('stock_on_hand', '>', 0)
                                    ->whereColumn('stock_on_hand', '<=', 'low_stock_threshold'),
                            ),
                            'in_stock' => $query->whereHas(
                                'variant',
                                static fn (Builder $q): Builder => $q->where('track_inventory', true)
                                    ->whereColumn('stock_on_hand', '>', 'low_stock_threshold'),
                            ),
                            'untracked' => $query->whereHas(
                                'variant',
                                static fn (Builder $q): Builder => $q->where('track_inventory', false),
                            ),
                            default => $query,
                        };
                    }),
                SelectFilter::make('product_id')
                    ->label('Produk')
                    ->searchable()
                    ->options(static fn (): array => Product::query()
                        ->orderBy('slug')
                        ->get()
                        ->mapWithKeys(static fn (Product $product): array => [
                            $product->id => (string) ($product->getTranslation('name', 'id') ?: $product->getTranslation('name', 'en') ?: $product->slug),
                        ])
                        ->all())
                    ->query(static function (Builder $query, array $data): Builder {
                        $productId = $data['value'] ?? null;

                        if (blank($productId)) {
                            return $query;
                        }

                        return $query->whereHas(
                            'variant',
                            static function (Builder $q) use ($productId): Builder {
                                /** @var Builder<ProductVariant> $q */
                                return $q->withTrashed()->where('product_id', (int) $productId);
                            },
                        );
                    }),
            ]);
    }

    public static function formatProductVariantLabel(WishlistItem $record): string
    {
        $variant = $record->variant;

        if ($variant === null) {
            return 'Varian Dihapus';
        }

        $product = $variant->product;
        $productName = $product !== null
            ? (string) ($product->getTranslation('name', 'id') ?: $product->getTranslation('name', 'en'))
            : '-';
        $variantName = (string) ($variant->getTranslation('name', 'id') ?: $variant->getTranslation('name', 'en'));

        $label = ($productName === '' || $productName === $variantName)
            ? ($variantName !== '' ? $variantName : $productName)
            : "{$productName} — {$variantName}";

        if ($variant->trashed() || ($product !== null && $product->trashed())) {
            return "{$label} (Dihapus)";
        }

        return $label;
    }

    public static function formatStockLabel(WishlistItem $record): string
    {
        $variant = $record->variant;

        if ($variant === null || $variant->trashed() || ($variant->product !== null && $variant->product->trashed())) {
            return 'Dihapus';
        }

        if (! $variant->track_inventory) {
            return 'Pre-Order / ∞';
        }

        return $variant->stock_on_hand <= 0 ? 'Habis (0)' : "{$variant->stock_on_hand} pcs";
    }

    public static function resolveStockColor(WishlistItem $record): string
    {
        $variant = $record->variant;

        if ($variant === null || $variant->trashed() || ($variant->product !== null && $variant->product->trashed())) {
            return 'gray';
        }

        if (! $variant->track_inventory) {
            return 'info';
        }

        if ($variant->stock_on_hand <= 0) {
            return 'danger';
        }

        return $variant->stock_on_hand <= $variant->low_stock_threshold ? 'warning' : 'success';
    }
}
