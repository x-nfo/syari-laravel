<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Models\Order;
use App\Services\MetaConversionsService;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

class SendMetaPurchaseEvent implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    public function __construct(private readonly MetaConversionsService $meta) {}

    public function handle(OrderPaid $event): void
    {
        $meta = $this->meta;

        if (! $meta->isConfigured()) {
            return;
        }

        // Atomic claim: concurrent/duplicate OrderPaid deliveries can never double-send.
        $claimed = Order::query()
            ->whereKey($event->order->id)
            ->whereNull('meta_purchase_sent_at')
            ->update(['meta_purchase_sent_at' => now()]);

        if ($claimed !== 1) {
            return;
        }

        try {
            $sent = $meta->sendPurchase($event->order->refresh());
        } catch (Throwable $e) {
            $this->releaseClaim($event->order->id);

            throw $e;
        }

        if (! $sent) {
            $this->releaseClaim($event->order->id);
        }
    }

    private function releaseClaim(int $orderId): void
    {
        Order::query()->whereKey($orderId)->update(['meta_purchase_sent_at' => null]);
    }
}
