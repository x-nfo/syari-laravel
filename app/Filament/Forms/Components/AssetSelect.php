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
            ->allowHtml()
            ->getOptionLabelFromRecordUsing(static fn (Asset $record): string => self::optionHtml($record))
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
            ->allowHtml()
            ->getOptionLabelFromRecordUsing(static fn (Asset $record): string => self::optionHtml($record))
            ->helperText('Aset tambahan dari Media Library akan digabung ke galeri.');
    }

    public static function optionHtml(Asset $asset): string
    {
        $safeName = e($asset->name);
        $dimensions = $asset->width && $asset->height
            ? ' <span style="color:#6b7280;font-size:0.75rem;">('.$asset->width.'×'.$asset->height.')</span>'
            : '';

        if (! $asset->isImage()) {
            return "<span style=\"display:inline-flex;align-items:center;gap:8px;\"><span>{$safeName}{$dimensions}</span></span>";
        }

        $safeUrl = e($asset->url(preferPreview: true));
        $thumb = "<img src=\"{$safeUrl}\" alt=\"\" style=\"width:28px;height:28px;object-fit:cover;border-radius:4px;border:1px solid rgba(0,0,0,0.1);flex-shrink:0;\" />";

        return "<span style=\"display:inline-flex;align-items:center;gap:8px;\">{$thumb}<span>{$safeName}{$dimensions}</span></span>";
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
