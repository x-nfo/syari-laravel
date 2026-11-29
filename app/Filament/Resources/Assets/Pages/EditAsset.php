<?php

namespace App\Filament\Resources\Assets\Pages;

use App\Filament\Resources\Assets\AssetResource;
use App\Models\Asset;
use App\Services\Media\AssetLibraryService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use LogicException;

class EditAsset extends EditRecord
{
    protected static string $resource = AssetResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof Asset) {
            throw new LogicException('Expected an asset record.');
        }

        $file = $data['file'] ?? null;
        unset($data['file'], $data['disk']);

        if (isset($data['alt_text']) && is_array($data['alt_text'])) {
            $data['alt_text'] = app(AssetLibraryService::class)->normalizeTranslations($data['alt_text']);
        }

        $record->fill($data);

        if ($file instanceof TemporaryUploadedFile) {
            return app(AssetLibraryService::class)->replaceUpload($record, $file);
        }

        $record->save();

        return $record;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn (Asset $record): bool => app(AssetLibraryService::class)->isInUse($record))
                ->tooltip(function (Asset $record): ?string {
                    $service = app(AssetLibraryService::class);
                    $usage = $service->usage($record);

                    return $usage === []
                        ? null
                        : 'Tidak dapat dihapus: masih digunakan oleh '.$service->usageLabel($usage).'.';
                }),
        ];
    }
}
