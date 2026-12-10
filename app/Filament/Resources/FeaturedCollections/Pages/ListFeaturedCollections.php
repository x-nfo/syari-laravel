<?php

namespace App\Filament\Resources\FeaturedCollections\Pages;

use App\Filament\Resources\FeaturedCollections\FeaturedCollectionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFeaturedCollections extends ListRecords
{
    protected static string $resource = FeaturedCollectionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
