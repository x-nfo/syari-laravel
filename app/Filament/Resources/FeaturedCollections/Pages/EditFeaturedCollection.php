<?php

namespace App\Filament\Resources\FeaturedCollections\Pages;

use App\Filament\Resources\FeaturedCollections\FeaturedCollectionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditFeaturedCollection extends EditRecord
{
    protected static string $resource = FeaturedCollectionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
