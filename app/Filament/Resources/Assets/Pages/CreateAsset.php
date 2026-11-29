<?php

namespace App\Filament\Resources\Assets\Pages;

use App\Filament\Resources\Assets\AssetResource;
use App\Services\Media\AssetLibraryService;
use App\Support\MediaHelper;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class CreateAsset extends CreateRecord
{
    protected static string $resource = AssetResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $file = $data['file'] ?? null;
        unset($data['file']);

        if (! $file instanceof TemporaryUploadedFile) {
            throw ValidationException::withMessages([
                'data.file' => 'File aset wajib diunggah.',
            ]);
        }

        return app(AssetLibraryService::class)->storeUpload(
            file: $file,
            disk: isset($data['disk']) ? (string) $data['disk'] : MediaHelper::catalogDisk(),
            name: isset($data['name']) ? (string) $data['name'] : null,
            altText: is_array($data['alt_text'] ?? null) ? $data['alt_text'] : null,
        );
    }
}
