<?php

namespace App\Services;

use App\Models\Order;
use App\Models\SiteSetting;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Server-side Meta Conversions API (CAPI) sender.
 *
 * Privacy contract: nothing derived from Order::$code may reach Meta. The event id
 * is an HMAC of the numeric id, and event_source_url is a neutral storefront URL.
 * Customer PII is only ever sent as SHA-256 hashes, as Meta requires.
 */
class MetaConversionsService
{
    /** Meta rejects events older than 7 days; keep a margin. */
    private const int MAX_EVENT_AGE_SECONDS = 6 * 86400;

    public function isConfigured(?SiteSetting $settings = null): bool
    {
        $settings ??= SiteSetting::current();

        return $this->validPixelId($settings) !== null
            && is_string($settings->meta_capi_token)
            && trim($settings->meta_capi_token) !== '';
    }

    /**
     * Opaque, stable per order, safe to share with Meta (dedup key).
     */
    public function purchaseEventId(Order $order): string
    {
        return 'purchase_'.substr(hash_hmac('sha256', "order:{$order->id}", (string) config('app.key')), 0, 32);
    }

    /**
     * @return bool true when Meta accepted the event, false when intentionally skipped
     *
     * @throws RequestException when Meta rejects the request (caller decides about retry)
     */
    public function sendPurchase(Order $order): bool
    {
        $settings = SiteSetting::current();

        if (! $this->isConfigured($settings)) {
            return false;
        }

        $paidAt = $order->paid_at ?? now();

        if ($paidAt->timestamp < now()->subSeconds(self::MAX_EVENT_AGE_SECONDS)->timestamp) {
            Log::warning('Meta CAPI Purchase skipped: payment is older than the accepted window.', [
                'order_id' => $order->id,
            ]);

            return false;
        }

        $payload = [
            'data' => [$this->buildPurchaseEvent($order, $paidAt->timestamp)],
        ];

        $testCode = trim((string) $settings->meta_test_event_code);
        if ($testCode !== '') {
            $payload['test_event_code'] = $testCode;
        }

        $version = (string) config('services.meta.graph_version', 'v23.0');

        Http::withToken((string) $settings->meta_capi_token)
            ->asJson()
            ->timeout(10)
            ->post("https://graph.facebook.com/{$version}/{$this->validPixelId($settings)}/events", $payload)
            ->throw();

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPurchaseEvent(Order $order, int $eventTime): array
    {
        $order->loadMissing('items');

        $contents = $order->items
            ->filter(static fn ($item): bool => $item->product_variant_id !== null)
            ->map(static fn ($item): array => [
                'id' => (string) $item->product_variant_id,
                'quantity' => (int) $item->quantity,
                'item_price' => (int) $item->unit_price,
            ])
            ->values()
            ->all();

        return [
            'event_name' => 'Purchase',
            'event_time' => $eventTime,
            'event_id' => $this->purchaseEventId($order),
            'action_source' => 'website',
            'event_source_url' => route('storefront.checkout', ['lang' => $order->locale === 'en' ? 'en' : 'id']),
            'user_data' => $this->buildUserData($order),
            'custom_data' => array_filter([
                'currency' => 'IDR',
                'value' => (int) $order->grand_total,
                'content_type' => 'product',
                'content_ids' => array_column($contents, 'id'),
                'contents' => $contents,
                'num_items' => (int) array_sum(array_column($contents, 'quantity')),
            ], static fn (mixed $value): bool => $value !== [] && $value !== null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildUserData(Order $order): array
    {
        $address = is_array($order->shipping_address) ? $order->shipping_address : [];

        [$firstName, $lastName] = $this->splitName((string) $order->customer_name);

        $hashed = [
            'em' => $this->hash($this->normalizeLower((string) $order->customer_email)),
            'ph' => $this->hash($this->normalizePhone((string) $order->customer_phone)),
            'fn' => $this->hash($firstName),
            'ln' => $this->hash($lastName),
            'ct' => $this->hash($this->normalizeAlpha((string) ($address['city'] ?? ''))),
            'st' => $this->hash($this->normalizeAlpha((string) ($address['province'] ?? ''))),
            'zp' => $this->hash($this->normalizeLower(str_replace(' ', '', (string) ($address['postal_code'] ?? '')))),
            'country' => $this->hash('id'),
            'external_id' => $order->user_id !== null ? $this->hash("user:{$order->user_id}") : null,
        ];

        return array_filter([
            ...array_map(static fn (?string $hash): ?array => $hash !== null ? [$hash] : null, $hashed),
            'fbp' => $order->fb_fbp,
            'fbc' => $order->fb_fbc,
            'client_ip_address' => $order->fb_client_ip,
            'client_user_agent' => $order->fb_user_agent,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    private function validPixelId(SiteSetting $settings): ?string
    {
        $pixelId = $settings->meta_pixel_id;

        return is_string($pixelId) && preg_match('/^\d{5,20}$/', $pixelId) === 1 ? $pixelId : null;
    }

    private function hash(string $value): ?string
    {
        return $value === '' ? null : hash('sha256', $value);
    }

    private function normalizeLower(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    private function normalizeAlpha(string $value): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($value));
    }

    /**
     * Indonesian numbers to E.164 digits without "+": 0812... and 812... become 62812...
     */
    private function normalizePhone(string $value): string
    {
        $digits = (string) preg_replace('/\D+/', '', $value);

        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        return str_starts_with($digits, '62') ? $digits : '62'.$digits;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', mb_strtolower(trim($name)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($parts === []) {
            return ['', ''];
        }

        $first = array_shift($parts);

        return [$first, implode(' ', $parts)];
    }
}
