<?php

namespace App\Console\Commands;

use App\Enums\OrderState;
use App\Mail\PaymentReminderMail;
use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendPaymentRemindersCommand extends Command
{
    protected $signature = 'karima:send-payment-reminders
        {--hours-before=3 : Send reminder when remaining payment window is at or below this many hours}
        {--min-age-minutes=60 : Minimum order age in minutes before sending a reminder}
        {--dry-run : List eligible orders without sending emails or updating timestamps}';

    protected $description = 'Queue idempotent payment reminder emails for unpaid orders approaching their payment deadline';

    public function handle(): int
    {
        $hoursBeforeOption = $this->option('hours-before');
        $hoursBefore = is_numeric($hoursBeforeOption) && (int) $hoursBeforeOption > 0
            ? (int) $hoursBeforeOption
            : 3;

        $minAgeOption = $this->option('min-age-minutes');
        $minAgeMinutes = is_numeric($minAgeOption) && (int) $minAgeOption >= 0
            ? (int) $minAgeOption
            : 60;

        $dryRun = (bool) $this->option('dry-run');
        $now = now();
        $windowEnd = $now->copy()->addHours($hoursBefore);
        $minPlacedBefore = $now->copy()->subMinutes($minAgeMinutes);

        $query = Order::query()
            ->where('state', OrderState::AwaitingPayment)
            ->whereNull('payment_receipt_path')
            ->whereNull('payment_reminder_sent_at')
            ->whereNotNull('payment_expires_at')
            ->where('payment_expires_at', '>', $now)
            ->where('payment_expires_at', '<=', $windowEnd)
            ->where(static function ($q) use ($minPlacedBefore): void {
                $q->where('placed_at', '<=', $minPlacedBefore)
                    ->orWhere(static function ($nested) use ($minPlacedBefore): void {
                        $nested->whereNull('placed_at')->where('created_at', '<=', $minPlacedBefore);
                    });
            });

        $matchedCount = 0;
        $sentCount = 0;
        $failedCount = 0;

        foreach ($query->lazyById(100) as $order) {
            $matchedCount++;

            if ($dryRun) {
                $deadline = $order->formattedPaymentExpiresAt() ?? 'n/a';
                $this->line(" - #{$order->code} ({$order->customer_email}) | expires: {$deadline}");

                continue;
            }

            $claimed = 0;

            try {
                // Atomic idempotency guard: claim reminder slot before queueing mail
                $claimed = Order::query()
                    ->whereKey($order->id)
                    ->where('state', OrderState::AwaitingPayment)
                    ->whereNull('payment_receipt_path')
                    ->whereNull('payment_reminder_sent_at')
                    ->update(['payment_reminder_sent_at' => now()]);

                if ($claimed === 0) {
                    continue;
                }

                Mail::to($order->customer_email)->queue(new PaymentReminderMail($order));
                $sentCount++;
            } catch (Throwable $e) {
                // Release the claimed slot on failure so the next run retries instead of losing the reminder forever
                if ($claimed > 0) {
                    Order::query()->whereKey($order->id)->update(['payment_reminder_sent_at' => null]);
                }

                $failedCount++;
                Log::error('Failed to queue payment reminder email', [
                    'order_id' => $order->id,
                    'order_code' => $order->code,
                    'error' => $e->getMessage(),
                ]);
                $this->warn("Failed reminder for #{$order->code}: {$e->getMessage()}");
            }
        }

        if ($matchedCount === 0) {
            $this->info('No unpaid orders need a payment reminder right now.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info("[DRY-RUN] Found {$matchedCount} unpaid order(s) eligible for payment reminder.");

            return self::SUCCESS;
        }

        Log::info('Payment reminder batch finished', [
            'matched' => $matchedCount,
            'sent' => $sentCount,
            'failed' => $failedCount,
            'hours_before' => $hoursBefore,
        ]);

        $this->info("Queued {$sentCount} payment reminder email(s).");

        return self::SUCCESS;
    }
}
