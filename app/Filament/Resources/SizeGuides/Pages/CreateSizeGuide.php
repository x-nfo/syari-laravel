<?php

namespace App\Filament\Resources\SizeGuides\Pages;

use App\Filament\Resources\SizeGuides\Schemas\SizeGuideForm;
use App\Filament\Resources\SizeGuides\SizeGuideResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSizeGuide extends CreateRecord
{
    protected static string $resource = SizeGuideResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return SizeGuideForm::dehydrateToRecord($data);
    }
}
