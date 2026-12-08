<?php

namespace App\Filament\Forms\Components;

use App\Models\Asset;
use App\Services\Media\SvgSanitizer;
use App\Support\MediaHelper;
use Closure;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Throwable;

/**
 * Reusable "media source" field that lets editors either pick an existing
 * Media Library asset or upload a new file inline.
 *
 * Two source columns are bound:
 * - a path column (e.g. `image_url`) holding the uploaded file (or the
 *   library asset path when only a library asset was chosen), and
 * - the matching asset id column (e.g. `image_asset_id`) used for library
 *   usage tracking so the asset cannot be deleted while referenced.
 *
 * Models read the asset first then fall back to the path, so uploaded files
 * keep working exactly as before.
 */
final class MediaSource
{
    private const IMAGE_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/avif',
        'image/gif',
    ];

    /**
     * Logo/branding uploads also accept SVG and ICO, matching the previous FileUpload image() rules.
     */
    public const BRANDING_MIME_TYPES = [
        ...self::IMAGE_MIME_TYPES,
        'image/svg+xml',
        'image/vnd.microsoft.icon',
        'image/x-icon',
    ];

    private const VIDEO_MIME_TYPES = [
        'video/mp4',
        'video/webm',
    ];

    /**
     * @param  array<int, string>|null  $acceptedFileTypes
     * @return array<int, Component>
     */
    public static function make(
        string $pathField,
        string $assetField,
        string $label,
        string $directory,
        string $uploadLabel = 'Unggah File Baru',
        string $relation = 'imageAsset',
        ?array $acceptedFileTypes = null,
        int $maxSize = 5120,
        bool $imageEditor = true,
        ?string $fileHelperText = null,
        ?Closure $modifyRelationshipQuery = null,
    ): array {
        $disk = MediaHelper::catalogDisk();

        $upload = FileUpload::make($pathField)
            ->label($label)
            ->disk($disk)
            ->directory($directory)
            ->visibility('public')
            ->maxSize($maxSize)
            ->acceptedFileTypes($acceptedFileTypes ?? self::IMAGE_MIME_TYPES)
            ->visible(fn (Get $get): bool => (bool) $get("{$assetField}_use_upload"))
            ->dehydrated(fn (Get $get): bool => (bool) $get("{$assetField}_use_upload"))
            ->saveUploadedFileUsing(static function (BaseFileUpload $component, TemporaryUploadedFile $file): ?string {
                if (strtolower((string) $file->getMimeType()) !== SvgSanitizer::MIME) {
                    return $component->saveUploadedFile($file);
                }

                $clean = app(SvgSanitizer::class)->sanitize(
                    (string) file_get_contents((string) $file->getRealPath()),
                );

                $path = trim($component->getDirectory() ?? '', '/').'/'.$component->getUploadedFileNameForStorage($file);

                $written = Storage::disk($component->getDiskName())->put($path, $clean, [
                    'visibility' => 'public',
                    'mimetype' => SvgSanitizer::MIME,
                ]);

                if ($written === false) {
                    throw new RuntimeException('Gagal menyimpan file SVG.');
                }

                return $path;
            })
            ->afterStateUpdated(function (?string $state, Set $set) use ($assetField): void {
                if (filled($state)) {
                    $set($assetField, null);
                }
            });

        if ($imageEditor) {
            $upload->image()->imageEditor();
        }

        if ($fileHelperText !== null) {
            $upload->helperText($fileHelperText);
        }

        return [
            Toggle::make("{$assetField}_use_upload")
                ->label($uploadLabel)
                ->helperText('Aktifkan untuk mengunggah file baru; biarkan mati untuk memakai aset dari Media Library.')
                ->default(false)
                ->live()
                ->dehydrated(false)
                ->afterStateHydrated(static function (Toggle $component, mixed $record = null) use ($pathField, $disk): void {
                    $value = is_object($record) ? data_get($record, $pathField) : null;

                    if (! is_string($value) || $value === '' || str_contains($value, '://') || str_starts_with($value, '//')) {
                        $component->state(false);

                        return;
                    }

                    try {
                        $component->state(Storage::disk($disk)->exists($value));
                    } catch (Throwable) {
                        $component->state(false);
                    }
                }),

            Select::make($assetField)
                ->label("{$label} (Media Library)")
                ->relationship($relation, 'name', $modifyRelationshipQuery)
                ->searchable(['name'])
                ->preload()
                ->getOptionLabelFromRecordUsing(static fn (Asset $record): string => self::optionLabel($record))
                ->visible(fn (Get $get): bool => ! (bool) $get("{$assetField}_use_upload"))
                ->dehydrated(fn (Get $get): bool => ! (bool) $get("{$assetField}_use_upload"))
                ->helperText(static function (?Model $record) use ($pathField): string {
                    $value = is_object($record) ? data_get($record, $pathField) : null;

                    return is_string($value) && $value !== ''
                        ? "Media saat ini: {$value}"
                        : 'Pilih aset dari pusat media.';
                }),

            $upload,
        ];
    }

    /**
     * Video variant of {@see self::make()} for hero/banner backgrounds.
     *
     * @return array<int, Component>
     */
    public static function video(
        string $pathField,
        string $assetField,
        string $label,
        string $directory,
        string $relation = 'videoAsset',
    ): array {
        return self::make(
            pathField: $pathField,
            assetField: $assetField,
            label: $label,
            directory: $directory,
            uploadLabel: 'Unggah Video Baru',
            relation: $relation,
            acceptedFileTypes: self::VIDEO_MIME_TYPES,
            maxSize: 51200,
            imageEditor: false,
            fileHelperText: 'Format MP4 atau WEBM, maksimal 50 MB. Gambar banner di atas dipakai sebagai poster/fallback.',
            modifyRelationshipQuery: static fn (Builder $query): Builder => $query->where('mime_type', 'like', 'video/%'),
        );
    }

    private static function optionLabel(Asset $asset): string
    {
        $dimensions = $asset->width && $asset->height
            ? " ({$asset->width}×{$asset->height})"
            : '';

        return $asset->name.$dimensions;
    }
}
