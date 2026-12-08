<?php

namespace App\Filament\Resources\Assets\Schemas;

use App\Support\MediaHelper;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class AssetForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('file')
                ->label('File Aset')
                ->helperText('Gambar JPG, PNG, WEBP, AVIF, GIF, SVG, video MP4/WEBM, atau dokumen PDF. Video maksimal 50 MB.')
                ->acceptedFileTypes([
                    'image/jpeg',
                    'image/png',
                    'image/webp',
                    'image/avif',
                    'image/gif',
                    'image/svg+xml',
                    'video/mp4',
                    'video/webm',
                    'application/pdf',
                ])
                ->maxSize(51200)
                ->storeFiles(false)
                ->required(fn (string $operation): bool => $operation === 'create')
                ->afterStateUpdated(function (mixed $state, Get $get, Set $set): void {
                    if (! $state instanceof TemporaryUploadedFile) {
                        return;
                    }

                    if (filled($get('name'))) {
                        return;
                    }

                    $set('name', Str::headline(pathinfo($state->getClientOriginalName(), PATHINFO_FILENAME)));
                })
                ->columnSpanFull(),

            TextInput::make('name')
                ->label('Nama Aset')
                ->maxLength(255)
                ->placeholder('Otomatis dari nama file'),

            Select::make('disk')
                ->label('Penyimpanan')
                ->options([
                    'public' => 'Local public (development)',
                    'r2' => 'Cloudflare R2 (production)',
                ])
                ->default(MediaHelper::catalogDisk())
                ->disabled(fn (string $operation): bool => $operation === 'edit')
                ->helperText('Disk penyimpanan file aset.'),

            TextInput::make('alt_text.id')
                ->label('Alt Text (ID)')
                ->maxLength(255)
                ->helperText('Deskripsi singkat untuk aksesibilitas & SEO.'),

            TextInput::make('alt_text.en')
                ->label('Alt Text (EN)')
                ->maxLength(255),
        ]);
    }
}
