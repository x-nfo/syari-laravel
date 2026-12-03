<?php

namespace App\Filament\Resources\Products\Pages;

use App\Data\Catalog\ProductImportOptions;
use App\Enums\CatalogTransferStatus;
use App\Enums\CatalogTransferType;
use App\Enums\PermissionName;
use App\Enums\ProductImportMode;
use App\Enums\ProductImportStockPolicy;
use App\Filament\Resources\Products\ProductResource;
use App\Jobs\ImportProductsJob;
use App\Models\CatalogTransfer;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog\ProductImportService;
use App\Services\Catalog\ProductImportValidator;
use App\Services\Catalog\SpreadsheetReader;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class ImportProducts extends Page
{
    use WithFileUploads;

    protected static string $resource = ProductResource::class;

    protected string $view = 'filament.resources.products.pages.import-products';

    protected static ?string $title = 'Import & Riwayat Transfer Katalog Produk';

    protected ?string $subheading = 'Unggah file Excel (.xlsx) atau CSV untuk validasi dry-run sebelum menyimpan perubahan ke katalog.';

    public ?TemporaryUploadedFile $upload = null;

    public string $mode = 'upsert';

    public string $stockPolicy = 'ignore_existing';

    public bool $restoreTrashed = false;

    public bool $syncEmptyCollections = false;

    public bool $runAsync = false;

    #[Locked]
    public ?string $stagedPath = null;

    #[Locked]
    public ?string $stagedFormat = null;

    #[Locked]
    public ?string $stagedOriginalFilename = null;

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $previewSummary = null;

    public static function canAccess(array $parameters = []): bool
    {
        return Gate::allows('import', Product::class);
    }

    public function mount(): void
    {
        Gate::authorize('import', Product::class);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadTemplate')
                ->label('Download Template (.xlsx)')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->url(static fn (): string => route('admin.catalog-transfers.template'), shouldOpenInNewTab: true),
            Action::make('backToProducts')
                ->label('Kembali ke Produk')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(static fn (): string => ProductResource::getUrl('index')),
        ];
    }

    public function canAdjustInventory(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->hasPermission(PermissionName::InventoryAdjust);
    }

    /**
     * @return array<string, string>
     */
    public function getModeOptions(): array
    {
        return ProductImportMode::options();
    }

    /**
     * @return array<string, string>
     */
    public function getStockPolicyOptions(): array
    {
        return ProductImportStockPolicy::options($this->canAdjustInventory());
    }

    public function runDryRun(): void
    {
        Gate::authorize('import', Product::class);

        $this->validate([
            'upload' => ['required', 'file', 'max:10240', 'mimes:xlsx,csv,txt'],
            'mode' => ['required', 'string'],
            'stockPolicy' => ['required', 'string'],
        ], [
            'upload.required' => 'Pilih file .xlsx atau .csv terlebih dahulu.',
            'upload.mimes' => 'Format file harus .xlsx atau .csv.',
            'upload.max' => 'Ukuran file maksimum adalah 10 MB.',
        ]);

        if (! $this->upload instanceof TemporaryUploadedFile) {
            return;
        }

        $options = $this->resolvedOptions();
        $this->authorizeStockPolicy($options);

        // Clean up previous staged upload if user re-uploads
        $this->cleanupStagedFile();

        $originalName = $this->upload->getClientOriginalName();
        $format = app(SpreadsheetReader::class)->detectFormat($originalName);
        $storedName = 'staged-'.Str::ulid().".{$format}";
        $storedPath = $this->upload->storeAs('catalog-transfers/uploads', $storedName, 'local');

        if (! is_string($storedPath) || $storedPath === '') {
            Notification::make()
                ->title('Gagal menyimpan file upload')
                ->danger()
                ->send();

            return;
        }

        $this->stagedPath = $storedPath;
        $this->stagedFormat = $format;
        $this->stagedOriginalFilename = $originalName;

        $absolutePath = Storage::disk('local')->path($storedPath);
        $validation = app(ProductImportValidator::class)->validateFile($absolutePath, $format, $options);
        $this->previewSummary = $validation->toSummaryArray();

        if ($validation->hasFatalErrors()) {
            Notification::make()
                ->title('Validasi file gagal')
                ->body($validation->fatalErrors[0] ?? 'Format file tidak valid.')
                ->danger()
                ->send();

            return;
        }

        if ($validation->errorRows > 0) {
            Notification::make()
                ->title('Dry-Run selesai dengan catatan error')
                ->body("{$validation->validRows} baris valid siap diimpor, {$validation->errorRows} baris memiliki error validasi.")
                ->warning()
                ->send();

            return;
        }

        Notification::make()
            ->title('Dry-Run lulus tanpa error')
            ->body("{$validation->validRows} baris siap diproses ({$validation->productsToCreate} produk baru, {$validation->productsToUpdate} produk diperbarui).")
            ->success()
            ->send();
    }

    public function resetPreview(): void
    {
        $this->cleanupStagedFile();
        $this->upload = null;
        $this->previewSummary = null;
    }

    public function executeImport(): void
    {
        Gate::authorize('import', Product::class);

        if ($this->stagedPath === null || $this->stagedFormat === null || $this->previewSummary === null) {
            Notification::make()
                ->title('Jalankan validasi dry-run terlebih dahulu')
                ->warning()
                ->send();

            return;
        }

        abort_unless($this->isValidStagedPath($this->stagedPath), 403);

        if (! (bool) ($this->previewSummary['can_import_any'] ?? false)) {
            Notification::make()
                ->title('Tidak ada baris valid untuk diimpor')
                ->danger()
                ->send();

            return;
        }

        $options = $this->resolvedOptions();
        $this->authorizeStockPolicy($options);

        $totalRows = (int) ($this->previewSummary['total_rows'] ?? 0);
        $shouldQueue = $this->runAsync || $totalRows > ProductImportService::SYNC_ROW_THRESHOLD;

        $transfer = CatalogTransfer::query()->create([
            'user_id' => Auth::id(),
            'type' => CatalogTransferType::ProductImport,
            'status' => CatalogTransferStatus::Pending,
            'format' => $this->stagedFormat,
            'options' => $options->toArray(),
            'source_disk' => 'local',
            'source_path' => $this->stagedPath,
            'original_filename' => $this->stagedOriginalFilename,
            'total_rows' => $totalRows,
        ]);

        // Transfer now owns the staged file
        $this->stagedPath = null;
        $this->stagedFormat = null;
        $this->stagedOriginalFilename = null;
        $this->previewSummary = null;
        $this->upload = null;

        if ($shouldQueue) {
            ImportProductsJob::dispatch($transfer->id);

            Notification::make()
                ->title('Import Masuk Antrean Horizon')
                ->body("Sebanyak {$totalRows} baris sedang diproses di latar belakang. Pantau progres pada tabel riwayat di bawah.")
                ->info()
                ->send();

            return;
        }

        $completed = app(ProductImportService::class)->runTransfer($transfer);

        $body = "Produk: +{$completed->products_created} baru, {$completed->products_updated} diperbarui. "
            ."Varian: +{$completed->variants_created} baru, {$completed->variants_updated} diperbarui.";

        if ($completed->failed_rows > 0) {
            $body .= " {$completed->failed_rows} baris gagal (unduh Laporan Error di tabel riwayat).";
        }

        $notification = Notification::make()
            ->title($completed->status === CatalogTransferStatus::Completed ? 'Import Katalog Selesai' : 'Import Selesai dengan Error')
            ->body($body);

        if ($completed->status === CatalogTransferStatus::Completed) {
            $notification->success();
        } else {
            $notification->warning();
        }

        $notification->send();
    }

    /**
     * @return Collection<int, CatalogTransfer>
     */
    public function getRecentTransfers(): Collection
    {
        $user = Auth::user();
        $isSuperAdmin = $user instanceof User && $user->isSuperAdmin();

        return CatalogTransfer::query()
            ->with('user')
            ->when(! $isSuperAdmin, static fn ($q) => $q->where('user_id', Auth::id()))
            ->latest('id')
            ->limit(20)
            ->get();
    }

    public function hasActiveTransfers(): bool
    {
        return $this->getRecentTransfers()->contains(
            static fn (CatalogTransfer $t): bool => ! $t->status->isTerminal(),
        );
    }

    public function signedDownloadUrl(CatalogTransfer $transfer, string $kind): string
    {
        return URL::temporarySignedRoute(
            'admin.catalog-transfers.download',
            now()->addHours(24),
            ['transfer' => $transfer->ulid, 'kind' => $kind],
        );
    }

    private function resolvedOptions(): ProductImportOptions
    {
        return ProductImportOptions::fromArray([
            'mode' => $this->mode,
            'stock_policy' => $this->stockPolicy,
            'restore_trashed' => $this->restoreTrashed,
            'sync_empty_collections' => $this->syncEmptyCollections,
        ]);
    }

    private function authorizeStockPolicy(ProductImportOptions $options): void
    {
        if ($options->stockPolicy->requiresInventoryAdjustPermission()) {
            abort_unless($this->canAdjustInventory(), 403, 'Anda tidak memiliki izin inventory.adjust untuk mengubah stok varian existing.');
        }
    }

    private function isValidStagedPath(?string $path): bool
    {
        if ($path === null || $path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
            return false;
        }

        return preg_match('#^catalog-transfers/uploads/staged-[0-9A-Z]{26}\.(xlsx|csv)$#i', $path) === 1;
    }

    private function cleanupStagedFile(): void
    {
        if ($this->isValidStagedPath($this->stagedPath) && Storage::disk('local')->exists((string) $this->stagedPath)) {
            Storage::disk('local')->delete((string) $this->stagedPath);
        }

        $this->stagedPath = null;
        $this->stagedFormat = null;
        $this->stagedOriginalFilename = null;
    }
}
