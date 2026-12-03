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

class AwaitingPaymentMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly ?string $activationToken = null,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->order->locale === 'en'
            ? "Payment Instructions - Order #{$this->order->code}"
            : "Instruksi Pembayaran - Pesanan #{$this->order->code}";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $this->order->loadMissing('items');
        $settings = SiteSetting::current();
        $locale = $this->order->locale ?: 'id';

        $activationUrl = $this->activationToken !== null
            ? route('password.reset', [
                'token' => $this->activationToken,
                'email' => $this->order->customer_email,
            ])
            : null;

        return new Content(
            view: 'emails.awaiting-payment',
            with: [
                'order' => $this->order,
                'locale' => $locale,
                'bankName' => $settings->bank_name,
                'bankAccountNumber' => $settings->bank_account_number,
                'bankAccountHolder' => $settings->bank_account_holder,
                'paymentExpiryHours' => $settings->payment_expiry_hours ?: 24,
                'paymentExpiresAt' => $this->order->formattedPaymentExpiresAt(),
                'paymentInstructions' => $settings->paymentInstructions($locale),
                'confirmUrl' => URL::temporarySignedRoute('storefront.checkout.confirmation', now()->addDays(7), ['lang' => $locale, 'orderCode' => $this->order->code]),
                'activationUrl' => $activationUrl,
            ],
        );
    }
}
