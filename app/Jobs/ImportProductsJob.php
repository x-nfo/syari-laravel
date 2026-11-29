<?php

namespace App\Jobs;

use App\Enums\CatalogTransferStatus;
use App\Models\CatalogTransfer;
use App\Services\Catalog\ProductImportService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;
use Throwable;

class ImportProductsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public readonly int $transferId,
    ) {
        $this->onQueue('catalog-transfers');
    }

    public function handle(ProductImportService $importService): void
    {
        $transfer = CatalogTransfer::query()->with('user')->find($this->transferId);
        if ($transfer === null) {
            return;
        }

        $completed = $importService->runTransfer($transfer);
        $user = $completed->user;

        if ($user === null) {
            return;
        }

        $summaryText = "Produk: +{$completed->products_created} baru, {$completed->products_updated} diperbarui. "
            ."Varian: +{$completed->variants_created} baru, {$completed->variants_updated} diperbarui.";

        if ($completed->failed_rows > 0) {
            $summaryText .= " {$completed->failed_rows} baris gagal.";
        }

        $notification = Notification::make()
            ->title(match ($completed->status) {
                CatalogTransferStatus::Completed => 'Import Katalog Produk Selesai',
                CatalogTransferStatus::CompletedWithErrors => 'Import Selesai dengan Beberapa Error',
                default => 'Import Katalog Produk Gagal',
            })
            ->body($summaryText);

        if ($completed->status === CatalogTransferStatus::Completed) {
            $notification->success();
        } elseif ($completed->status === CatalogTransferStatus::CompletedWithErrors) {
            $notification->warning();
        } else {
            $notification->danger();
        }

        if ($completed->error_report_path !== null) {
            $errorUrl = URL::temporarySignedRoute(
                'admin.catalog-transfers.download',
                now()->addHours(24),
                ['transfer' => $completed->ulid, 'kind' => 'errors'],
            );

            $notification->actions([
                Action::make('download_errors')
                    ->label('Unduh Laporan Error')
                    ->url($errorUrl, shouldOpenInNewTab: true)
                    ->button(),
            ]);
        }

        $notification->sendToDatabase($user);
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
                'summary' => ['error' => $exception?->getMessage() ?? 'Job import gagal diproses.'],
                'finished_at' => now(),
            ]);
        }

        if ($transfer->user !== null) {
            Notification::make()
                ->title('Import Katalog Produk Gagal')
                ->body($exception?->getMessage() ?? 'Terjadi kesalahan saat mengimpor katalog.')
                ->danger()
                ->sendToDatabase($transfer->user);
        }
    }
}
