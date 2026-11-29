<?php

namespace App\Listeners;

use App\Events\OrderCancelled;
use App\Mail\OrderCancelledMail;
use Illuminate\Support\Facades\Mail;

class SendOrderCancelledEmail
{
    public function handle(OrderCancelled $event): void
    {
        Mail::to($event->order->customer_email)->queue(new OrderCancelledMail($event->order));
    }
}
