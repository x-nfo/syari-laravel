<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Mail\PaymentReceivedMail;
use Illuminate\Support\Facades\Mail;

class SendPaymentReceivedEmail
{
    public function handle(OrderPaid $event): void
    {
        Mail::to($event->order->customer_email)->queue(new PaymentReceivedMail($event->order));
    }
}
