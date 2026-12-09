<?php

namespace App\Filament\Resources\Products\Pages;

use App\Enums\CatalogTransferStatus;
use App\Enums\CatalogTransferType;
use App\Filament\Resources\Products\ProductResource;
use App\Jobs\ExportProductsJob;
use App\Models\CatalogTransfer;
use App\Models\Collection;
use App\Models\Product;
use App\Services\Catalog\ProductExportService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importProducts')
                ->label('Import Produk')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->visible(static fn (): bool => Gate::allows('import', Product::class))
                ->url(static fn (): string => ProductResource::getUrl('import')),

            Action::make('exportProducts')
                ->label('Export Produk')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(static fn (): bool => Gate::allows('export', Product::class))
                ->modalHeading('Export Katalog Produk')
                ->modalDescription('Mengekspor produk beserta seluruh varian, opsi warna/ukuran, koleksi, dan informasi stok (1 baris = 1 varian).')
                ->modalSubmitActionLabel('Mulai Export')
                ->form([
                    Radio::make('format')
                        ->label('Format File')
                        ->options([
                            'xlsx' => 'Excel (.xlsx) — Direkomendasikan',
                            'csv' => 'CSV (UTF-8 BOM)',
                        ])
                        ->default('xlsx')
                        ->required(),
                    Radio::make('description_format')
                        ->label('Format Deskripsi Produk')
                        ->options([
                            'html' => 'HTML Asli — Mempertahankan bold, paragraf & list (untuk backup/re-import)',
                            'plain' => 'Plain Text — Bersih tanpa tag <p> / HTML (nyaman dibaca di Excel)',
                        ])
                        ->default('html')
                        ->required(),
                    Radio::make('scope')
                        ->label('Cakupan Produk')
                        ->options([
                            'all' => 'Seluruh Produk',
                            'published_only' => 'Hanya Produk Published',
                            'featured_only' => 'Hanya Produk Featured',
                        ])
                        ->default('all')
                        ->required(),
                    Select::make('collection_ids')
                        ->label('Filter Koleksi (Opsional)')
                        ->multiple()
                        ->searchable()
                        ->options(static fn (): array => Collection::query()
                            ->orderBy('slug')
                            ->get()
                            ->mapWithKeys(static fn (Collection $c): array => [
                                $c->id => (string) ($c->getTranslation('name', 'id', false) ?: $c->getTranslation('name', 'en', false) ?: $c->slug)." ({$c->slug})",
                            ])
                            ->all()),
                    Toggle::make('include_disabled_variants')
                        ->label('Sertakan varian nonaktif')
                        ->default(true),
                    Toggle::make('run_async')
                        ->label('Jalankan di latar belakang (Background Queue)')
                        ->helperText('Otomatis aktif jika estimasi data lebih dari '.ProductExportService::SYNC_VARIANT_THRESHOLD.' varian.')
                        ->default(false),
                ])
                ->action(function (array $data): ?BinaryFileResponse {
                    Gate::authorize('export', Product::class);

                    $format = ($data['format'] ?? 'xlsx') === 'csv' ? 'csv' : 'xlsx';
                    $scope = is_string($data['scope'] ?? null) ? $data['scope'] : 'all';

                    $filters = [
                        'include_disabled_variants' => (bool) ($data['include_disabled_variants'] ?? true),
                        'description_format' => ($data['description_format'] ?? 'html') === 'plain' ? 'plain' : 'html',
                    ];

                    if ($scope === 'published_only') {
                        $filters['is_enabled'] = true;
                    } elseif ($scope === 'featured_only') {
                        $filters['is_featured'] = true;
                    }

                    if (is_array($data['collection_ids'] ?? null) && $data['collection_ids'] !== []) {
                        $filters['collection_ids'] = $data['collection_ids'];
                    }

                    $exportService = app(ProductExportService::class);
                    $estimatedVariants = $exportService->estimateVariantCount($filters);
                    $runAsync = (bool) ($data['run_async'] ?? false) || $estimatedVariants > ProductExportService::SYNC_VARIANT_THRESHOLD;

                    $transfer = CatalogTransfer::query()->create([
                        'user_id' => Auth::id(),
                        'type' => CatalogTransferType::ProductExport,
                        'status' => CatalogTransferStatus::Pending,
                        'format' => $format,
                        'options' => $filters,
                        'source_disk' => 'local',
                        'total_rows' => $estimatedVariants,
                    ]);

                    if ($runAsync) {
                        ExportProductsJob::dispatch($transfer->id);

                        Notification::make()
                            ->title('Export Katalog Sedang Diproses')
                            ->body("Estimasi {$estimatedVariants} varian sedang diproses di antrean. Anda akan menerima notifikasi saat file siap diunduh.")
                            ->info()
                            ->send();

                        return null;
                    }

                    $completed = $exportService->runTransfer($transfer);
                    $relativePath = $completed->result_path;
                    if ($relativePath === null || ! Storage::disk($completed->source_disk)->exists($relativePath)) {
                        Notification::make()
                            ->title('Gagal membuat file export')
                            ->danger()
                            ->send();

                        return null;
                    }

                    $downloadName = 'karima-products-'.now()->format('Ymd-His').".{$format}";

                    return response()->download(
                        Storage::disk($completed->source_disk)->path($relativePath),
                        $downloadName,
                    );
                }),

            CreateAction::make(),
        ];
    }
}
