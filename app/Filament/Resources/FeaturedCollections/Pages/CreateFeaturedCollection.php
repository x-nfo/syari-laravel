<?php

namespace App\Filament\Resources\FeaturedCollections\Pages;

use App\Filament\Resources\FeaturedCollections\FeaturedCollectionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateFeaturedCollection extends CreateRecord
{
    protected static string $resource = FeaturedCollectionResource::class;
}
