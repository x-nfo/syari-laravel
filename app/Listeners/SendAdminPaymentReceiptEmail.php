<?php

namespace App\Listeners;

use App\Events\PaymentReceiptUploaded;
use App\Mail\AdminPaymentReceiptMail;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Mail;

class SendAdminPaymentReceiptEmail
{
    public function handle(PaymentReceiptUploaded $event): void
    {
        $adminEmail = SiteSetting::current()->admin_email ?: (string) config('services.karima.admin_email', 'info@karimasyari.com');

        Mail::to($adminEmail)->queue(new AdminPaymentReceiptMail($event->order));
    }
}
