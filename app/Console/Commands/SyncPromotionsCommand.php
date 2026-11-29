<?php

namespace App\Console\Commands;

use App\Models\Promotion;
use Illuminate\Console\Command;

class SyncPromotionsCommand extends Command
{
    protected $signature = 'karima:sync-promotions';

    protected $description = 'Deactivate and mark expired promotions as cleaned up';

    public function handle(): int
    {
        $expiredCount = Promotion::query()
            ->where('is_cleaned_up', false)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<', now())
            ->update([
                'is_active' => false,
                'is_cleaned_up' => true,
            ]);

        $this->info("Promotion sync completed. Expired promotions cleaned up: {$expiredCount}.");

        return self::SUCCESS;
    }
}
