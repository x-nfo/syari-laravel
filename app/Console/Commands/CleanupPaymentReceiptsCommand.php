<?php

namespace App\Console\Commands;

use App\Enums\OrderState;
use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupPaymentReceiptsCommand extends Command
{
    protected $signature = 'karima:cleanup-payment-receipts {--days=30 : Retention period in days}';

    protected $description = 'Delete old payment receipt files from Paid, Delivered, or Cancelled orders after retention period';

    public function handle(): int
    {
        $retentionDays = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($retentionDays);

        $orders = Order::query()
            ->whereIn('state', OrderState::cleanupEligibleStates())
            ->whereNotNull('payment_receipt_path')
            ->where('updated_at', '<', $cutoff)
            ->get();

        $deletedCount = 0;

        foreach ($orders as $order) {
            $path = $order->payment_receipt_path;
            if ($path !== null && $path !== '') {
                Storage::disk($order->payment_receipt_disk)->delete($path);
            }

            $order->update([
                'payment_receipt_path' => null,
            ]);

            $deletedCount++;
        }

        $this->info("Payment receipt cleanup completed. Processed: {$orders->count()}, deleted: {$deletedCount}.");

        return self::SUCCESS;
    }
}
