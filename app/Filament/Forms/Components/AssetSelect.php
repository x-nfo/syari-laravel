<?php

namespace App\Filament\Forms\Components;

use App\Models\Asset;
use App\Models\Product;
use Filament\Forms\Components\Select;

/**
 * Reusable picker for the Filament Media Library.
 *
 * Use {@see AssetSelect::make()} for a `featured_asset_id` belongs-to relation
 * and {@see AssetSelect::gallery()} for a `assets` many-to-many gallery.
 */
final class AssetSelect extends Select
{
    public static function make(?string $name = null): static
    {
        $name ??= 'featured_asset_id';

        return parent::make($name)
            ->label('Media Library')
            ->relationship('featuredAsset', 'name')
            ->searchable(['name'])
            ->preload()
            ->getOptionLabelFromRecordUsing(static fn (Asset $record): string => self::optionLabel($record))
            ->helperText('Pilih aset dari Media Library. Unggah aset baru di menu Katalog → Media Library.');
    }

    public static function gallery(?string $name = null): static
    {
        $name ??= 'assets';

        return parent::make($name)
            ->label('Galeri Media Library')
            ->relationship('assets', 'name')
            ->multiple()
            ->searchable(['name'])
            ->preload()
            ->getOptionLabelFromRecordUsing(static fn (Asset $record): string => self::optionLabel($record))
            ->helperText('Aset tambahan dari Media Library akan digabung ke galeri.');
    }

    private static function optionLabel(Asset $asset): string
    {
        $dimensions = $asset->width && $asset->height
            ? " ({$asset->width}×{$asset->height})"
            : '';

        return $asset->name.$dimensions;
    }

    /**
     * Persist the drag-and-drop order of the picked library gallery assets into
     * the `product_assets.sort_order` pivot column.
     *
     * @param  array<int, mixed>  $assetIds
     */
    public static function persistGalleryOrder(Product $product, array $assetIds): void
    {
        $order = collect($assetIds)
            ->filter(static fn (mixed $id): bool => is_numeric($id))
            ->map(static fn (mixed $id): int => (int) $id)
            ->values();

        if ($order->isEmpty()) {
            return;
        }

        $attached = $product->assets()->pluck('assets.id')->all();

        foreach ($order as $position => $assetId) {
            if (in_array($assetId, $attached, true)) {
                $product->assets()->updateExistingPivot($assetId, ['sort_order' => $position]);
            }
        }
    }
}
