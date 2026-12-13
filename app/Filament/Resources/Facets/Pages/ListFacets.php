<?php

namespace App\Filament\Resources\Facets\Pages;

use App\Filament\Resources\Facets\FacetResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFacets extends ListRecords
{
    protected static string $resource = FacetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
