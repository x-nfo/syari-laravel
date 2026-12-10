<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Pages\PageResource;
use App\Models\Page;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

class EditPage extends EditRecord
{
    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('openStorefront')
                ->label('Buka di Storefront')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->visible(function (): bool {
                    $record = $this->getRecord();

                    return $record instanceof Page && $record->is_published && Gate::allows('view', $record);
                })
                ->url(function (): string {
                    $record = $this->getRecord();

                    return $record instanceof Page ? $record->storefrontUrl() : '#';
                }, shouldOpenInNewTab: true),
            Action::make('previewStorefront')
                ->label('Pratinjau Draft')
                ->icon(Heroicon::OutlinedEye)
                ->color('warning')
                ->visible(function (): bool {
                    $record = $this->getRecord();

                    return $record instanceof Page && ! $record->is_published && Gate::allows('view', $record);
                })
                ->url(function (): string {
                    $record = $this->getRecord();

                    return $record instanceof Page ? $record->previewUrl() : '#';
                }, shouldOpenInNewTab: true),
            DeleteAction::make(),
        ];
    }
}
