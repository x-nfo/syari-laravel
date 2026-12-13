<?php

namespace App\Filament\Resources\Facets\Pages;

use App\Filament\Resources\Facets\FacetResource;
use Filament\Resources\Pages\CreateRecord;

class CreateFacet extends CreateRecord
{
    protected static string $resource = FacetResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
