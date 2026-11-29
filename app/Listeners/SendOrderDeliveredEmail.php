<?php

namespace App\Listeners;

use App\Events\OrderDelivered;
use App\Mail\OrderDeliveredMail;
use Illuminate\Support\Facades\Mail;

class SendOrderDeliveredEmail
{
    public function handle(OrderDelivered $event): void
    {
        Mail::to($event->order->customer_email)->queue(new OrderDeliveredMail($event->order));
    }
}
