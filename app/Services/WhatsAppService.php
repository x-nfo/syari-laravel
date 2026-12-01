<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppService
{
    /**
     * Send a WhatsApp message through the configured gateway.
     *
     * Failures are logged and swallowed so the main application flow is never interrupted.
     */
    public function send(string $phone, string $message): bool
    {
        $token = (string) config('services.whatsapp.token', '');
        $endpoint = (string) config('services.whatsapp.endpoint', '');
        $target = $this->normalizePhone($phone);

        if ($token === '' || $endpoint === '' || $target === '') {
            return false;
        }

        try {
            $response = Http::timeout(10)
                ->retry(2, 500, throw: false)
                ->withHeaders([
                    'Authorization' => $token,
                ])
                ->post($endpoint, [
                    'target' => $target,
                    'message' => $message,
                ]);

            if (! $response->successful()) {
                Log::warning('WhatsApp notification failed to send.', [
                    'target' => $target,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return false;
            }

            return true;
        } catch (Throwable $e) {
            Log::error('WhatsApp notification threw an exception.', [
                'target' => $target,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';

        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }
}
