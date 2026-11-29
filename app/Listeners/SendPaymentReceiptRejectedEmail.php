<?php

namespace App\Listeners;

use App\Events\PaymentReceiptRejected;
use App\Mail\PaymentReceiptRejectedMail;
use Illuminate\Support\Facades\Mail;

class SendPaymentReceiptRejectedEmail
{
    public function handle(PaymentReceiptRejected $event): void
    {
        Mail::to($event->order->customer_email)->queue(
            new PaymentReceiptRejectedMail($event->order, $event->reason),
        );
    }
}
