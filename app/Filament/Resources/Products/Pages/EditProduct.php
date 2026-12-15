<?php

namespace App\Filament\Resources\Products\Pages;

use App\Enums\PermissionName;
use App\Filament\Forms\Components\AssetSelect;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\ProductVariantSyncService;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Product $product */
        $product = $this->getRecord();

        return [
            ...$data,
            ...app(ProductVariantSyncService::class)->hydrateFormState($product),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return CreateProduct::ensureLocaleFallbacks($data);
    }

    protected function afterSave(): void
    {
        /** @var Product $product */
        $product = $this->getRecord();
        $rawState = $this->form->getRawState();
        $state = is_array($rawState) ? $rawState : $rawState->toArray();

        $actor = auth()->user();
        $canAdjustInventory = $actor instanceof User && $actor->hasPermission(PermissionName::InventoryAdjust);

        if (! $canAdjustInventory) {
            $existingVariants = $product->variants()->get();
            $byId = $existingVariants->keyBy('id');
            $bySku = $existingVariants->keyBy('sku');
            /** @var ProductVariant|null $first */
            $first = $existingVariants->first();

            $state['simple_stock'] = $first !== null ? $first->stock_on_hand : 0;
            $state['simple_original_stock'] = $first !== null ? $first->stock_on_hand : 0;
            $state['simple_track_inventory'] = $first !== null ? $first->track_inventory : true;
            $state['simple_low_stock_threshold'] = $first !== null ? $first->low_stock_threshold : 5;
            $state['bulk_stock'] = null;

            if (is_array($state['variant_rows'] ?? null)) {
                $state['variant_rows'] = array_map(
                    static function (mixed $row) use ($byId, $bySku): mixed {
                        if (! is_array($row)) {
                            return $row;
                        }

                        $matched = null;
                        if (isset($row['id']) && is_numeric($row['id'])) {
                            $matched = $byId->get((int) $row['id']);
                        }
                        if ($matched === null && isset($row['sku']) && is_string($row['sku'])) {
                            $matched = $bySku->get(trim($row['sku']));
                        }

                        if ($matched instanceof ProductVariant) {
                            $row['stock_on_hand'] = $matched->stock_on_hand;
                            $row['original_stock_on_hand'] = $matched->stock_on_hand;
                            $row['track_inventory'] = $matched->track_inventory;
                            $row['low_stock_threshold'] = $matched->low_stock_threshold;
                        } else {
                            $row['stock_on_hand'] = 0;
                            $row['original_stock_on_hand'] = null;
                        }

                        return $row;
                    },
                    $state['variant_rows'],
                );
            }
        }

        app(ProductVariantSyncService::class)->syncToDatabase($product, $state);

        $galleryIds = $state['assets'] ?? [];
        if (is_array($galleryIds)) {
            AssetSelect::persistGalleryOrder($product, $galleryIds);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
