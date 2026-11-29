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

class PaymentReceiptRejectedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly string $reason,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->order->locale === 'en'
            ? "Payment Proof Needs Re-upload - Order #{$this->order->code}"
            : "Bukti Transfer Perlu Diunggah Ulang - Pesanan #{$this->order->code}";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $baseUrl = rtrim((string) config('app.url', 'https://karimasyari.com'), '/');
        $locale = $this->order->locale ?: 'id';

        return new Content(
            view: 'emails.payment-receipt-rejected',
            with: [
                'order' => $this->order,
                'reason' => $this->reason,
                'locale' => $locale,
                'paymentExpiresAt' => $this->order->formattedPaymentExpiresAt(),
                'confirmUrl' => URL::signedRoute('storefront.checkout.confirmation', ['lang' => $locale, 'orderCode' => $this->order->code]),
            ],
        );
    }
}
