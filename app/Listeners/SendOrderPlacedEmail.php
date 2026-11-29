<?php

namespace App\Listeners;

use App\Events\OrderPlaced;
use App\Mail\AwaitingPaymentMail;
use Illuminate\Support\Facades\Mail;

class SendOrderPlacedEmail
{
    public function handle(OrderPlaced $event): void
    {
        Mail::to($event->order->customer_email)->queue(
            new AwaitingPaymentMail($event->order, $event->activationToken),
        );
    }
}
