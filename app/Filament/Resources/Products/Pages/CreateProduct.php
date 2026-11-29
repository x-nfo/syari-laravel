<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Forms\Components\AssetSelect;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Services\ProductVariantSyncService;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return self::ensureLocaleFallbacks($data);
    }

    protected function afterCreate(): void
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

    /**
     * Ensure Indonesian fallback mirrors English primary input when left blank.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function ensureLocaleFallbacks(array $data): array
    {
        if (isset($data['name']) && is_array($data['name'])) {
            $en = trim((string) ($data['name']['en'] ?? ''));
            $id = trim((string) ($data['name']['id'] ?? ''));
            $data['name']['en'] = $en !== '' ? $en : $id;
            $data['name']['id'] = $id !== '' ? $id : $en;
        }

        if (isset($data['description']) && is_array($data['description'])) {
            $enDesc = (string) ($data['description']['en'] ?? '');
            $idDesc = (string) ($data['description']['id'] ?? '');
            $data['description']['en'] = $enDesc !== '' ? $enDesc : $idDesc;
            $data['description']['id'] = $idDesc !== '' ? $idDesc : $enDesc;
        }

        return $data;
    }
}
