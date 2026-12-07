<?php

namespace App\Listeners;

use App\Events\PaymentReceiptUploaded;
use App\Mail\AdminPaymentReceiptMail;
use App\Models\SiteSetting;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendAdminPaymentReceiptEmail implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60];

    public function handle(PaymentReceiptUploaded $event): void
    {
        $adminEmail = trim((string) (SiteSetting::current()->admin_email ?: config('services.karima.admin_email', 'info@karimasyari.com')));

        if ($adminEmail === '') {
            Log::warning('Admin payment receipt email skipped: no admin email configured.', [
                'order_code' => $event->order->code,
            ]);

            return;
        }

        Mail::to($adminEmail)->queue(new AdminPaymentReceiptMail($event->order));
    }
}
