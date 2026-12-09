<?php

namespace App\Console\Commands;

use App\Enums\OrderState;
use App\Mail\PaymentReminderMail;
use App\Models\Order;
use App\Models\SiteSetting;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendPaymentRemindersCommand extends Command
{
    protected $signature = 'karima:send-payment-reminders
        {--hours-before= : Send reminder when remaining payment window is at or below this many hours (defaults to SiteSetting)}
        {--min-age-minutes=60 : Minimum order age in minutes before sending a reminder}
        {--dry-run : List eligible orders without sending emails or updating timestamps}';

    protected $description = 'Queue idempotent payment reminder emails for unpaid orders approaching their payment deadline';

    public function handle(): int
    {
        $hoursBeforeOption = $this->option('hours-before');
        $configuredHoursBefore = max(1, SiteSetting::current()->payment_reminder_hours_before ?: 3);
        $hoursBefore = is_numeric($hoursBeforeOption) && (int) $hoursBeforeOption > 0
            ? (int) $hoursBeforeOption
            : $configuredHoursBefore;

        $minAgeOption = $this->option('min-age-minutes');
        $minAgeMinutes = is_numeric($minAgeOption) && (int) $minAgeOption >= 0
            ? (int) $minAgeOption
            : 60;

        $dryRun = (bool) $this->option('dry-run');
        $now = now();
        $windowEnd = $now->copy()->addHours($hoursBefore);

        $query = Order::query()
            ->where('state', OrderState::AwaitingPayment)
            ->whereNull('payment_receipt_path')
            ->whereNull('payment_reminder_sent_at')
            ->whereNotNull('payment_expires_at')
            ->where('payment_expires_at', '>', $now)
            ->where('payment_expires_at', '<=', $windowEnd);

        $matchedCount = 0;
        $sentCount = 0;
        $failedCount = 0;

        foreach ($query->lazyById(100) as $order) {
            if (! $this->hasReachedReminderAge($order, $now, $minAgeMinutes)) {
                continue;
            }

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
                    ->where('payment_expires_at', '>', now())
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

    private function hasReachedReminderAge(Order $order, CarbonInterface $now, int $minAgeMinutes): bool
    {
        if ($minAgeMinutes <= 0) {
            return true;
        }

        $anchor = $order->placed_at ?? $order->created_at;
        if ($anchor === null) {
            return true;
        }

        $elapsedMinutes = $anchor->diffInMinutes($now, false);
        if ($elapsedMinutes >= $minAgeMinutes) {
            return true;
        }

        $deadline = $order->payment_expires_at;
        if ($deadline === null) {
            return false;
        }

        // Short-lived deadlines (such as 30-minute flash sales) cannot satisfy a 60-minute
        // minimum age; remind once at least half of their payment window has elapsed.
        $totalWindowMinutes = $anchor->diffInMinutes($deadline, false);
        if ($totalWindowMinutes > 0 && $totalWindowMinutes <= $minAgeMinutes) {
            return $elapsedMinutes >= (int) ceil($totalWindowMinutes / 2);
        }

        return false;
    }
}
