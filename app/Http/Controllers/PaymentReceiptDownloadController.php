<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentReceiptDownloadController extends Controller
{
    /** @var list<string> */
    private const array SAFE_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    public function __invoke(Request $request, Order $order): StreamedResponse|RedirectResponse
    {
        $path = (string) $order->payment_receipt_path;
        $disk = $order->payment_receipt_disk !== '' ? $order->payment_receipt_disk : 'local';

        abort_if(
            $path === ''
            || str_contains($path, '..')
            || str_contains($path, "\0")
            || ! str_starts_with($path, 'payment-receipts/'),
            404,
        );

        $providedHash = (string) $request->query('hash', '');
        abort_unless(
            $providedHash !== '' && hash_equals($order->paymentReceiptSignatureHash(), $providedHash),
            403,
        );

        abort_unless(Storage::disk($disk)->exists($path), 404);

        $mime = (string) (Storage::disk($disk)->mimeType($path) ?: 'application/octet-stream');
        $safeMime = in_array($mime, self::SAFE_MIMES, true) ? $mime : 'application/octet-stream';

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';
        $filename = basename($path);

        return Storage::disk($disk)->response($path, $filename, [
            'Content-Type' => $safeMime,
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
