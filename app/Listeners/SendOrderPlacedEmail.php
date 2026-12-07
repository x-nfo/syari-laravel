<?php

namespace App\Listeners;

use App\Events\OrderPlaced;
use App\Mail\AwaitingPaymentMail;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

class SendOrderPlacedEmail implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60];

    public function handle(OrderPlaced $event): void
    {
        Mail::to($event->order->customer_email)->queue(
            new AwaitingPaymentMail($event->order, $event->activationToken),
        );
    }
}
