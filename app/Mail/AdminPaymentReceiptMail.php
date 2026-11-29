<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminPaymentReceiptMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Order $order,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[PROOF OF PAYMENT] Order #{$this->order->code} - {$this->order->customer_name}",
        );
    }

    public function content(): Content
    {
        $baseUrl = rtrim((string) config('app.url', 'https://karimasyari.com'), '/');

        return new Content(
            view: 'emails.admin-payment-receipt',
            with: [
                'order' => $this->order,
                'receiptUrl' => $this->order->paymentReceiptUrl(),
                'adminOrderUrl' => "{$baseUrl}/admin/orders/{$this->order->id}/edit",
            ],
        );
    }
}
