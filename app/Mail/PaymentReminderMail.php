<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\SiteSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class PaymentReminderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Order $order,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->order->locale === 'en'
            ? "Payment Reminder - Order #{$this->order->code}"
            : "Pengingat Pembayaran - Pesanan #{$this->order->code}";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $settings = SiteSetting::current();
        $baseUrl = rtrim((string) config('app.url', 'https://karimasyari.com'), '/');
        $locale = $this->order->locale ?: 'id';

        return new Content(
            view: 'emails.payment-reminder',
            with: [
                'order' => $this->order,
                'locale' => $locale,
                'bankName' => $settings->bank_name,
                'bankAccountNumber' => $settings->bank_account_number,
                'bankAccountHolder' => $settings->bank_account_holder,
                'paymentExpiresAt' => $this->order->formattedPaymentExpiresAt(),
                'paymentInstructions' => $settings->paymentInstructions($locale),
                'confirmUrl' => URL::signedRoute('storefront.checkout.confirmation', ['lang' => $locale, 'orderCode' => $this->order->code]),
            ],
        );
    }
}
