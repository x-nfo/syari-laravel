<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class OrderDeliveredMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Order $order,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->order->locale === 'en'
            ? "Order Completed - #{$this->order->code}"
            : "Pesanan Selesai - #{$this->order->code}";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $baseUrl = rtrim((string) config('app.url', 'https://karimasyari.com'), '/');
        $locale = $this->order->locale ?: 'id';

        return new Content(
            view: 'emails.order-delivered',
            with: [
                'order' => $this->order,
                'locale' => $locale,
                'orderUrl' => URL::signedRoute('storefront.checkout.confirmation', ['lang' => $locale, 'orderCode' => $this->order->code]),
            ],
        );
    }
}
