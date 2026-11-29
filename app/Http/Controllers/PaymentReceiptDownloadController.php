<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentReceiptDownloadController extends Controller
{
    public function __invoke(Order $order): StreamedResponse|RedirectResponse
    {
        $path = (string) $order->payment_receipt_path;
        $disk = $order->payment_receipt_disk !== '' ? $order->payment_receipt_disk : 'local';

        abort_if($path === '' || str_contains($path, '..'), 404);
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->download($path);
    }
}
