<?php

namespace App\Filament\Resources\Facets\Pages;

use App\Filament\Resources\Facets\FacetResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditFacet extends EditRecord
{
    protected static string $resource = FacetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription('Menghapus facet juga menghapus semua nilai facet di dalamnya dan melepasnya dari produk.'),
        ];
    }
}
