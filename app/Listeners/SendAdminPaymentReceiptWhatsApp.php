<?php

namespace App\Listeners;

use App\Events\PaymentReceiptUploaded;
use App\Models\SiteSetting;
use App\Services\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

class SendAdminPaymentReceiptWhatsApp implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60];

    public function __construct(
        private readonly WhatsAppService $whatsAppService,
    ) {}

    public function handle(PaymentReceiptUploaded $event): void
    {
        $settings = SiteSetting::current();

        if (! $settings->whatsapp_notifications_enabled) {
            return;
        }

        $adminPhone = $settings->admin_whatsapp ?: (string) config('services.whatsapp.admin_phone', '');

        if (trim($adminPhone) === '') {
            return;
        }

        $order = $event->order;
        $total = 'Rp '.number_format((int) $order->grand_total, 0, ',', '.');

        $message = implode("\n", [
            'Bukti transfer baru telah diunggah.',
            '',
            "Kode Order: {$order->code}",
            "Nama Pelanggan: {$order->customer_name}",
            'No. Telepon: '.($order->customer_phone ?: '-'),
            "Total Tagihan: {$total}",
            '',
            'Silakan verifikasi pembayaran di panel admin: '.url('/admin'),
        ]);

        $this->whatsAppService->send($adminPhone, $message);
    }
}
