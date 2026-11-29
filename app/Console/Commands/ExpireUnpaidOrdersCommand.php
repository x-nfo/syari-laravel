<?php

namespace App\Console\Commands;

use App\Enums\OrderState;
use App\Enums\StockMovementType;
use App\Models\Order;
use App\Models\SiteSetting;
use App\Services\CancelOrderAction;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExpireUnpaidOrdersCommand extends Command
{
    protected $signature = 'karima:expire-unpaid-orders
        {--hours= : Override per-order payment_expires_at and expire orders older than N hours}
        {--dry-run : List expired orders without cancelling or restoring stock}';

    protected $description = 'Auto-cancel unpaid bank-transfer orders past payment_expires_at and restore reserved variant stock';

    public function handle(CancelOrderAction $cancelOrderAction): int
    {
        $hoursOption = $this->option('hours');
        $explicitOverrideHours = is_numeric($hoursOption) && (int) $hoursOption > 0
            ? (int) $hoursOption
            : null;
        $fallbackHours = max(1, SiteSetting::current()->payment_expiry_hours ?: 24);
        $dryRun = (bool) $this->option('dry-run');

        $graceCutoff = now()->subMinutes(Order::PAYMENT_GRACE_MINUTES);
        $legacyCutoff = now()->subHours($explicitOverrideHours ?? $fallbackHours);

        $query = Order::query()
            ->where('state', OrderState::AwaitingPayment)
            ->whereNull('payment_receipt_path');

        if ($explicitOverrideHours !== null) {
            $query->where(static function (Builder $q) use ($legacyCutoff): void {
                $q->where('placed_at', '<=', $legacyCutoff)
                    ->orWhere(static function (Builder $nested) use ($legacyCutoff): void {
                        $nested->whereNull('placed_at')->where('created_at', '<=', $legacyCutoff);
                    });
            });
        } else {
            $query->where(static function (Builder $q) use ($graceCutoff, $legacyCutoff): void {
                $q->where(static function (Builder $snapshot) use ($graceCutoff): void {
                    $snapshot->whereNotNull('payment_expires_at')
                        ->where('payment_expires_at', '<=', $graceCutoff);
                })->orWhere(static function (Builder $legacy) use ($legacyCutoff): void {
                    $legacy->whereNull('payment_expires_at')
                        ->where(static function (Builder $anchor) use ($legacyCutoff): void {
                            $anchor->where('placed_at', '<=', $legacyCutoff)
                                ->orWhere(static function (Builder $created) use ($legacyCutoff): void {
                                    $created->whereNull('placed_at')->where('created_at', '<=', $legacyCutoff);
                                });
                        });
                });
            });
        }

        $matchedCount = 0;
        $cancelledCount = 0;
        $failedCount = 0;

        foreach ($query->lazyById(100) as $order) {
            $matchedCount++;

            if ($dryRun) {
                $deadline = $order->formattedPaymentExpiresAt() ?? 'n/a';
                $this->line(" - #{$order->code} ({$order->customer_email}) | deadline: {$deadline}");

                continue;
            }

            $reason = $order->locale === 'en'
                ? 'Automatically cancelled — payment deadline expired'
                : 'Otomatis dibatalkan — melewati batas waktu pembayaran';

            try {
                $cancelOrderAction->execute(
                    order: $order,
                    reason: $reason,
                    byAdmin: true,
                    movementType: StockMovementType::OrderExpired,
                );
                $cancelledCount++;
            } catch (Throwable $e) {
                $failedCount++;
                Log::error('Failed to auto-expire unpaid order', [
                    'order_id' => $order->id,
                    'order_code' => $order->code,
                    'error' => $e->getMessage(),
                ]);
                $this->warn("Skipped order #{$order->code}: {$e->getMessage()}");
            }
        }

        if ($matchedCount === 0) {
            $this->info('No expired unpaid orders found.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info("[DRY-RUN] Found {$matchedCount} expired unpaid order(s).");

            return self::SUCCESS;
        }

        Log::info('Auto-expired unpaid orders batch finished', [
            'matched' => $matchedCount,
            'cancelled' => $cancelledCount,
            'failed' => $failedCount,
            'override_hours' => $explicitOverrideHours,
        ]);

        $this->info("Auto-cancelled {$cancelledCount} expired unpaid order(s) and restored inventory.");

        return self::SUCCESS;
    }
}
