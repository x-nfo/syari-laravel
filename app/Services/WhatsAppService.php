<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class WhatsAppService
{
    /**
     * Send a WhatsApp message through the configured gateway.
     *
     * Returns false when the gateway or target phone is not configured, so callers
     * can skip silently. Throws when a configured send actually fails so queued
     * listeners retry via the queue instead of losing the notification.
     */
    public function send(string $phone, string $message): bool
    {
        $token = (string) config('services.whatsapp.token', '');
        $endpoint = (string) config('services.whatsapp.endpoint', '');
        $target = $this->normalizePhone($phone);

        if ($token === '' || $endpoint === '' || $target === '') {
            Log::warning('WhatsApp notification skipped: gateway or target not configured.', [
                'has_token' => $token !== '',
                'has_endpoint' => $endpoint !== '',
                'has_target' => $target !== '',
            ]);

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
        } catch (Throwable $e) {
            Log::error('WhatsApp notification threw an exception.', [
                'target' => $target,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException('WhatsApp notification failed: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            Log::warning('WhatsApp notification failed to send.', [
                'target' => $target,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new RuntimeException("WhatsApp notification failed with HTTP status {$response->status()}.");
        }

        return true;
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
