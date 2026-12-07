<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Mail\PaymentReceivedMail;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

class SendPaymentReceivedEmail implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60];

    public function handle(OrderPaid $event): void
    {
        Mail::to($event->order->customer_email)->queue(new PaymentReceivedMail($event->order));
    }
}
