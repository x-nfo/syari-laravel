<?php

namespace App\Filament\Resources\ColorSwatches\Pages;

use App\Filament\Resources\ColorSwatches\ColorSwatchResource;
use App\Models\ColorSwatch;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditColorSwatch extends EditRecord
{
    protected static string $resource = ColorSwatchResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var ColorSwatch $record */
        $record = $this->getRecord();
        $data['colors'] = $record->resolvedColors();

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
