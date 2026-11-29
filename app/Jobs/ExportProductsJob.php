<?php

namespace App\Jobs;

use App\Enums\CatalogTransferStatus;
use App\Models\CatalogTransfer;
use App\Services\Catalog\ProductExportService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;
use Throwable;

class ExportProductsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public readonly int $transferId,
    ) {
        $this->onQueue('catalog-transfers');
    }

    public function handle(ProductExportService $exportService): void
    {
        $transfer = CatalogTransfer::query()->with('user')->find($this->transferId);
        if ($transfer === null) {
            return;
        }

        $completed = $exportService->runTransfer($transfer);
        $user = $completed->user;

        if ($user === null || $completed->result_path === null) {
            return;
        }

        $downloadUrl = URL::temporarySignedRoute(
            'admin.catalog-transfers.download',
            now()->addHours(24),
            ['transfer' => $completed->ulid, 'kind' => 'result'],
        );

        Notification::make()
            ->title('Export Katalog Produk Selesai')
            ->body("Berhasil mengekspor {$completed->processed_rows} varian ke format ".strtoupper($completed->format).'.')
            ->success()
            ->actions([
                Action::make('download')
                    ->label('Unduh File')
                    ->url($downloadUrl, shouldOpenInNewTab: true)
                    ->button(),
            ])
            ->sendToDatabase($user);
    }

    public function failed(?Throwable $exception): void
    {
        $transfer = CatalogTransfer::query()->with('user')->find($this->transferId);
        if ($transfer === null) {
            return;
        }

        if (! $transfer->status->isTerminal()) {
            $transfer->update([
                'status' => CatalogTransferStatus::Failed,
                'summary' => ['error' => $exception?->getMessage() ?? 'Job gagal diproses.'],
                'finished_at' => now(),
            ]);
        }

        if ($transfer->user !== null) {
            Notification::make()
                ->title('Export Katalog Produk Gagal')
                ->body($exception?->getMessage() ?? 'Terjadi kesalahan saat mengekspor katalog.')
                ->danger()
                ->sendToDatabase($transfer->user);
        }
    }
}
