<?php

namespace App\Listeners;

use App\Events\PaymentReceiptRejected;
use App\Mail\PaymentReceiptRejectedMail;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

class SendPaymentReceiptRejectedEmail implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60];

    public function handle(PaymentReceiptRejected $event): void
    {
        Mail::to($event->order->customer_email)->queue(
            new PaymentReceiptRejectedMail($event->order, $event->reason),
        );
    }
}
