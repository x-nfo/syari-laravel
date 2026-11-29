<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Services\Media\AssetLibraryService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class CleanupOrphanAssetsCommand extends Command
{
    protected $signature = 'karima:cleanup-orphan-assets
        {--days=30 : Hapus aset tak terpakai yang lebih tua dari jumlah hari ini}
        {--dry-run : Tampilkan aset yang akan dihapus tanpa benar-benar menghapus}';

    protected $description = 'Menghapus aset Media Library yang tidak direferensikan katalog/konten dan sudah melewati masa simpan.';

    public function handle(AssetLibraryService $assets): int
    {
        $days = max(1, (int) $this->option('days'));
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = Carbon::now()->subDays($days);

        $deleted = 0;
        $matched = 0;
        $bytes = 0;
        $skipped = 0;

        Asset::query()
            ->where('created_at', '<=', $cutoff)
            ->chunkById(100, function ($chunk) use ($assets, $dryRun, &$deleted, &$matched, &$bytes, &$skipped): void {
                foreach ($chunk as $asset) {
                    if ($assets->isInUse($asset)) {
                        $skipped++;

                        continue;
                    }

                    $bytes += (int) $asset->file_size;

                    if ($dryRun) {
                        $matched++;
                        $this->line("[dry-run] {$asset->name} ({$asset->source_path})");

                        continue;
                    }

                    try {
                        $asset->delete();
                        $deleted++;
                        $matched++;
                    } catch (\Throwable $exception) {
                        report($exception);
                        $this->warn("Gagal menghapus aset #{$asset->id}: {$exception->getMessage()}");
                    }
                }
            });

        $mode = $dryRun ? 'Simulasi' : 'Berhasil';
        $this->info(sprintf(
            '%s: %d aset %s, %d dilewati (masih dipakai), ~%.2f MB.',
            $mode,
            $matched,
            $dryRun ? 'akan dihapus' : 'dihapus',
            $skipped,
            $bytes / (1024 * 1024),
        ));

        return self::SUCCESS;
    }
}
