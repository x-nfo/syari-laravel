<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PaymentReceivedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Order $order,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->order->locale === 'en'
            ? "Payment Verified - Order #{$this->order->code}"
            : "Pembayaran Terverifikasi - Pesanan #{$this->order->code}";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.payment-received',
            with: [
                'order' => $this->order,
                'locale' => $this->order->locale ?: 'id',
            ],
        );
    }
}
