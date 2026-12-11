<?php

namespace App\Filament\Resources\Assets\Tables;

use App\Models\Asset;
use App\Services\Media\AssetLibraryService;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

class AssetsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('preview')
                    ->label('Preview')
                    ->state(fn (Asset $record): ?string => $record->isImage() ? $record->url() : null)
                    ->height(40)
                    ->square(),

                TextColumn::make('name')
                    ->label('Nama Aset')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),

                TextColumn::make('mime_type')
                    ->label('Tipe')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => self::formatMimeType($state))
                    ->color(fn (?string $state): string => self::mimeColor($state)),

                TextColumn::make('dimensions')
                    ->label('Dimensi')
                    ->state(fn (Asset $record): string => $record->width && $record->height
                        ? "{$record->width} × {$record->height}"
                        : '—'),

                TextColumn::make('file_size')
                    ->label('Ukuran')
                    ->state(fn (Asset $record): string => Number::fileSize((int) $record->file_size))
                    ->sortable(),

                TextColumn::make('disk')
                    ->label('Disk')
                    ->badge()
                    ->color('gray'),

                TextColumn::make('url')
                    ->label('URL Publik')
                    ->state(fn (Asset $record): string => $record->sourceUrl())
                    ->copyable()
                    ->copyMessage('URL aset disalin')
                    ->limit(48)
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Tipe File')
                    ->options([
                        'image' => 'Gambar',
                        'video' => 'Video',
                        'application/pdf' => 'PDF',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! is_string($value) || $value === '') {
                            return $query;
                        }

                        return match ($value) {
                            'image' => $query->where('mime_type', 'like', 'image/%'),
                            'video' => $query->where('mime_type', 'like', 'video/%'),
                            default => $query->where('mime_type', $value),
                        };
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (Asset $record): bool => app(AssetLibraryService::class)->isInUse($record))
                    ->tooltip(function (Asset $record): ?string {
                        $service = app(AssetLibraryService::class);
                        $usage = $service->usage($record);

                        return $usage === []
                            ? null
                            : 'Tidak dapat dihapus: masih digunakan oleh '.$service->usageLabel($usage).'.';
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        // Force per-record deletion so the AssetObserver runs and
                        // blocks bulk-removing assets that are still in use.
                        ->fetchSelectedRecords()
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    private static function formatMimeType(?string $state): string
    {
        if ($state === null || $state === '') {
            return '—';
        }

        return strtoupper(str($state)->after('/')->toString());
    }

    private static function mimeColor(?string $state): string
    {
        return match (true) {
            is_string($state) && str_starts_with($state, 'image/') => 'success',
            is_string($state) && str_starts_with($state, 'video/') => 'warning',
            $state === 'application/pdf' => 'danger',
            default => 'gray',
        };
    }
}
