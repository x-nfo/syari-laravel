<?php

namespace App\Listeners;

use App\Events\OrderShipped;
use App\Mail\OrderShippedMail;
use Illuminate\Support\Facades\Mail;

class SendOrderShippedEmail
{
    public function handle(OrderShipped $event): void
    {
        Mail::to($event->order->customer_email)->queue(new OrderShippedMail($event->order));
    }
}
