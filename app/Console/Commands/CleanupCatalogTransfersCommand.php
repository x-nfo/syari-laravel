<?php

namespace App\Console\Commands;

use App\Models\CatalogTransfer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupCatalogTransfersCommand extends Command
{
    protected $signature = 'karima:cleanup-catalog-transfers
        {--days=7 : Hapus file transfer yang sudah melewati batas hari simpan}';

    protected $description = 'Membersihkan file export, upload import, dan error report katalog yang kedaluwarsa dari private storage.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deletedFiles = 0;
        $cleanedRecords = 0;

        CatalogTransfer::query()
            ->where(static function ($query) use ($cutoff): void {
                $query->whereNotNull('expires_at')->where('expires_at', '<=', now())
                    ->orWhere(static function ($fallback) use ($cutoff): void {
                        $fallback->whereNull('expires_at')->where('created_at', '<=', $cutoff);
                    });
            })
            ->where(static function ($query): void {
                $query->whereNotNull('source_path')
                    ->orWhereNotNull('result_path')
                    ->orWhereNotNull('error_report_path');
            })
            ->chunkById(100, function ($transfers) use (&$deletedFiles, &$cleanedRecords): void {
                foreach ($transfers as $transfer) {
                    $disk = Storage::disk($transfer->source_disk);

                    foreach (['source_path', 'result_path', 'error_report_path'] as $column) {
                        $path = $transfer->{$column};
                        if (is_string($path) && $path !== '' && $disk->exists($path)) {
                            $disk->delete($path);
                            $deletedFiles++;
                        }
                    }

                    $transfer->update([
                        'source_path' => null,
                        'result_path' => null,
                        'error_report_path' => null,
                    ]);
                    $cleanedRecords++;
                }
            });

        $this->info("Berhasil membersihkan {$deletedFiles} file dari {$cleanedRecords} riwayat transfer katalog.");

        return self::SUCCESS;
    }
}
