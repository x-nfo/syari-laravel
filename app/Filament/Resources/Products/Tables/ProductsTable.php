<?php

namespace App\Filament\Resources\Products\Tables;

use App\Enums\CatalogTransferStatus;
use App\Enums\CatalogTransferType;
use App\Models\CatalogTransfer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Catalog\ProductExportService;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with([
                'imageAsset:id,disk,source_path',
                'featuredAsset:id,disk,source_path',
                'variants:id,product_id,track_inventory,stock_on_hand,low_stock_threshold',
            ]))
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('Foto')
                    ->state(fn (Product $record): ?string => $record->primaryImageUrl())
                    ->checkFileExistence(false)
                    ->square(),
                TextColumn::make('name_en')
                    ->label('Nama Produk')
                    ->state(fn (Product $record): string => (string) ($record->getTranslation('name', 'en') ?: $record->getTranslation('name', 'id')))
                    ->weight('medium'),
                TextColumn::make('slug')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('variants_count')
                    ->label('Varian')
                    ->state(static fn (Product $record): int => $record->variants->count())
                    ->badge(),
                TextColumn::make('stock_status')
                    ->label('Total Stok')
                    ->badge()
                    ->state(static function (Product $record): string {
                        $tracked = $record->variants->where('track_inventory', true);
                        if ($tracked->isEmpty()) {
                            return 'Pre-Order / Unlimited';
                        }

                        $total = (int) $tracked->sum('stock_on_hand');
                        $outCount = $tracked->filter(static fn (ProductVariant $v): bool => $v->stock_on_hand <= 0)->count();

                        if ($total <= 0) {
                            return 'Habis (0)';
                        }

                        return $outCount > 0 ? "{$total} pcs ({$outCount} varian habis)" : "{$total} pcs";
                    })
                    ->color(static function (Product $record): string {
                        $tracked = $record->variants->where('track_inventory', true);
                        if ($tracked->isEmpty()) {
                            return 'info';
                        }

                        $total = (int) $tracked->sum('stock_on_hand');
                        if ($total <= 0) {
                            return 'danger';
                        }

                        $hasLow = $tracked->contains(static fn (ProductVariant $v): bool => $v->stock_on_hand <= $v->low_stock_threshold);

                        return $hasLow ? 'warning' : 'success';
                    }),
                TextColumn::make('weight')
                    ->label('Berat (g)')
                    ->sortable(),
                IconColumn::make('is_enabled')
                    ->label('Tayang')
                    ->boolean(),
                IconColumn::make('is_featured')
                    ->label('Unggulan')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('stock_level')
                    ->label('Status Stok')
                    ->options([
                        'out_of_stock' => 'Ada Varian Habis (0)',
                        'low_stock' => 'Ada Varian Menipis',
                        'untracked' => 'Pre-Order / Tidak Dilacak',
                    ])
                    ->query(static function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        return match ($value) {
                            'out_of_stock' => $query->whereHas('variants', static fn (Builder $vq): Builder => $vq
                                ->where('track_inventory', true)
                                ->where('stock_on_hand', '<=', 0)),
                            'low_stock' => $query->whereHas('variants', static fn (Builder $vq): Builder => $vq
                                ->where('track_inventory', true)
                                ->where('stock_on_hand', '>', 0)
                                ->whereColumn('stock_on_hand', '<=', 'low_stock_threshold')),
                            'untracked' => $query->whereHas('variants', static fn (Builder $vq): Builder => $vq
                                ->where('track_inventory', false)),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('exportSelected')
                        ->label('Export Terpilih')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->visible(static fn (): bool => Gate::allows('export', Product::class))
                        ->form([
                            Radio::make('format')
                                ->label('Format File')
                                ->options([
                                    'xlsx' => 'Excel (.xlsx)',
                                    'csv' => 'CSV (UTF-8 BOM)',
                                ])
                                ->default('xlsx')
                                ->required(),
                            Radio::make('description_format')
                                ->label('Format Deskripsi Produk')
                                ->options([
                                    'html' => 'HTML Asli (untuk backup/re-import)',
                                    'plain' => 'Plain Text (tanpa tag HTML)',
                                ])
                                ->default('html')
                                ->required(),
                        ])
                        ->action(function (EloquentCollection $records, array $data): ?BinaryFileResponse {
                            Gate::authorize('export', Product::class);

                            $format = ($data['format'] ?? 'xlsx') === 'csv' ? 'csv' : 'xlsx';
                            $descriptionFormat = ($data['description_format'] ?? 'html') === 'plain' ? 'plain' : 'html';
                            $productIds = $records->modelKeys();

                            $transfer = CatalogTransfer::query()->create([
                                'user_id' => Auth::id(),
                                'type' => CatalogTransferType::ProductExport,
                                'status' => CatalogTransferStatus::Pending,
                                'format' => $format,
                                'options' => [
                                    'product_ids' => $productIds,
                                    'include_disabled_variants' => true,
                                    'description_format' => $descriptionFormat,
                                ],
                                'source_disk' => 'local',
                            ]);

                            $completed = app(ProductExportService::class)->runTransfer($transfer);
                            if ($completed->result_path === null) {
                                return null;
                            }

                            $downloadName = 'karima-products-selected-'.now()->format('Ymd-His').".{$format}";

                            return response()->download(
                                Storage::disk($completed->source_disk)->path($completed->result_path),
                                $downloadName,
                            );
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
