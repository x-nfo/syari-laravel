<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Forms\Components\AssetSelect;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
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
