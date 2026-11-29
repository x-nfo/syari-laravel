<?php

namespace App\Filament\Resources\ColorSwatches\Pages;

use App\Filament\Resources\ColorSwatches\ColorSwatchResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListColorSwatches extends ListRecords
{
    protected static string $resource = ColorSwatchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
