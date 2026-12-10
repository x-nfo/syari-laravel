<?php

namespace App\Services;

use App\Data\ShippingQuoteResult;
use App\Models\Cart;
use App\Models\SiteSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class RajaOngkirService
{
    private const int DESTINATION_CACHE_TTL_SECONDS = 86400;

    private const int EMPTY_RESULT_CACHE_TTL_SECONDS = 300;

    private const int DEFAULT_WEIGHT_GRAMS = 1000;

    private const int MIN_SEARCH_LENGTH = 3;

    /** @var array<string, string> */
    private const array COURIER_NAMES = [
        'jne' => 'JNE',
        'jnt' => 'J&T Express',
        'sicepat' => 'SiCepat',
        'pos' => 'POS Indonesia',
        'tiki' => 'TIKI',
        'anteraja' => 'AnterAja',
        'ninja' => 'Ninja Xpress',
        'lion' => 'Lion Parcel',
        'idexpress' => 'ID Express',
    ];

    private ?string $lastErrorCode = null;

    private ?string $lastErrorMessage = null;

    private readonly ShippingRateService $shippingRateService;

    public function __construct(?ShippingRateService $shippingRateService = null)
    {
        $this->shippingRateService = $shippingRateService ?? new ShippingRateService;
    }

    /**
     * All supported domestic couriers (code => display name).
     *
     * @return array<string, string>
     */
    public static function availableCouriers(): array
    {
        return self::COURIER_NAMES;
    }

    public function lastErrorCode(): ?string
    {
        return $this->lastErrorCode;
    }

    public function lastErrorMessage(): ?string
    {
        return $this->lastErrorMessage;
    }

    /**
     * Normalize a list of courier codes against the supported catalog.
     *
     * @param  array<int, mixed>  $couriers
     * @return array<int, string>
     */
    public static function normalizeCouriers(array $couriers): array
    {
        $supported = array_keys(self::COURIER_NAMES);
        $normalized = [];

        foreach ($couriers as $courier) {
            if (! is_string($courier)) {
                continue;
            }
            $code = strtolower(trim($courier));
            if ($code !== '' && in_array($code, $supported, true) && ! in_array($code, $normalized, true)) {
                $normalized[] = $code;
            }
        }

        return $normalized;
    }

    /**
     * Resolve currently enabled couriers from SiteSetting (DB) with fallback to config/env.
     *
     * @return array<int, string>
     */
    public function activeCouriers(): array
    {
        $configured = SiteSetting::current()->rajaongkir_couriers;

        if (is_array($configured)) {
            return self::normalizeCouriers($configured);
        }

        /** @var array<int, string> $fallback */
        $fallback = config('services.rajaongkir.couriers', array_keys(self::COURIER_NAMES));

        return self::normalizeCouriers($fallback);
    }

    /**
     * Calculate total shipping weight in grams for a cart.
     * Variant weight overrides product weight; falls back to 1000g if total is 0.
     */
    public function calculateCartWeight(Cart $cart): int
    {
        $cart->loadMissing('items.variant.product');

        $totalWeight = 0;

        foreach ($cart->items as $item) {
            if ($item->variant !== null) {
                $totalWeight += $item->variant->effectiveWeight() * $item->quantity;
            }
        }

        return $totalWeight > 0 ? $totalWeight : self::DEFAULT_WEIGHT_GRAMS;
    }

    /**
     * Search domestic destinations via RajaOngkir Komerce API.
     * Only caches verified API responses (never caches 429/5xx/connection failures).
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchDestinations(string $search, int $limit = 10, int $offset = 0): array
    {
        $this->clearLastError();

        $normalizedSearch = mb_strtolower(trim($search));
        if (mb_strlen($normalizedSearch) < self::MIN_SEARCH_LENGTH) {
            return [];
        }

        $apiKey = $this->apiKey();
        if ($apiKey === '') {
            Log::error('RajaOngkirService searchDestinations missing API key');
            $this->recordError('missing_api_key', 'Layanan pencarian wilayah pengiriman belum tersedia saat ini.');

            return [];
        }

        $normalizedLimit = max(1, min(50, $limit));
        $normalizedOffset = max(0, $offset);
        $cacheKey = "rajaongkir:dest:v2:{$normalizedSearch}:{$normalizedLimit}:{$normalizedOffset}";

        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            /** @var array<int, array<string, mixed>> $cached */
            return $cached;
        }

        try {
            $response = Http::withHeaders(['key' => $apiKey])
                ->connectTimeout(3)
                ->timeout(5)
                ->retry(1, 250, when: self::shouldRetry(...), throw: false)
                ->get($this->baseUrl().'/destination/domestic-destination', [
                    'search' => trim($search),
                    'limit' => $normalizedLimit,
                    'offset' => $normalizedOffset,
                ]);
        } catch (ConnectionException $e) {
            $this->recordError('connection_error', 'Layanan pencarian wilayah pengiriman sedang lambat merespons. Silakan coba lagi.');
            Log::error('RajaOngkirService searchDestinations connection error', [
                'search' => $normalizedSearch,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return [];
        } catch (RequestException $e) {
            $this->recordError('api_error', 'Gagal memuat daftar wilayah pengiriman. Silakan coba beberapa saat lagi.');
            Log::error('RajaOngkirService searchDestinations request error', [
                'search' => $normalizedSearch,
                'http_status' => $e->response->status(),
                'body' => $e->response->body(),
                'message' => $e->getMessage(),
            ]);

            return [];
        } catch (Throwable $e) {
            $this->recordError('api_error', 'Gagal memuat daftar wilayah pengiriman. Silakan coba beberapa saat lagi.');
            Log::error('RajaOngkirService searchDestinations unexpected error', [
                'search' => $normalizedSearch,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return [];
        }

        $rows = $this->extractResponseData($response, 'searchDestinations', ['search' => $normalizedSearch]);
        if ($rows === null) {
            return [];
        }

        $ttl = $rows !== [] ? self::DESTINATION_CACHE_TTL_SECONDS : self::EMPTY_RESULT_CACHE_TTL_SECONDS;
        Cache::put($cacheKey, $rows, $ttl);

        return $rows;
    }

    /**
     * Calculate domestic shipping cost for a single courier.
     * Only caches verified API responses (never caches 429/5xx/connection failures).
     *
     * @return array<int, array<string, mixed>>
     */
    public function calculateCost(int $origin, int $destination, int $weightGrams, string $courier): array
    {
        $this->clearLastError();

        $apiKey = $this->apiKey();
        if ($apiKey === '') {
            Log::error('RajaOngkirService calculateCost missing API key');
            $this->recordError('missing_api_key', 'Layanan perhitungan ongkos kirim belum tersedia saat ini.');

            return [];
        }

        $rates = $this->shippingRateService->getRates((string) $origin, (string) $destination, $weightGrams, $courier);

        $errorCode = $this->shippingRateService->lastErrorCode();
        if ($errorCode !== null) {
            $this->recordError($errorCode, (string) $this->shippingRateService->lastErrorMessage());
        }

        return $rates;
    }

    /**
     * Calculate shipping options across all configured couriers sorted by cost ascending.
     * Short-circuits immediately on rate limit (429) or auth failure to preserve API quota.
     *
     * @return array<int, array{id: string, courier_code: string, courier_name: string, service: string, description: string, cost: int, etd: string}>
     */
    public function calculateAllCouriers(int $destination, int $weightGrams, ?int $origin = null): array
    {
        $this->clearLastError();

        $originId = $origin ?? (int) config('services.rajaongkir.origin_id', 6186);
        $couriers = $this->activeCouriers();
        $options = [];
        $terminalErrorCode = null;
        $terminalErrorMessage = null;

        foreach ($couriers as $courier) {
            $courierCode = strtolower(trim($courier));
            if ($courierCode === '') {
                continue;
            }

            $rows = $this->calculateCost($originId, $destination, $weightGrams, $courierCode);

            if (in_array($this->lastErrorCode, ['rate_limited', 'unauthorized', 'missing_api_key'], true)) {
                $terminalErrorCode = $this->lastErrorCode;
                $terminalErrorMessage = $this->lastErrorMessage;
                break;
            }

            foreach ($rows as $row) {
                $service = (string) ($row['service'] ?? '');
                $cost = (int) ($row['cost'] ?? 0);

                if ($service === '' || $cost <= 0) {
                    continue;
                }

                $id = strtolower(preg_replace('/\s+/', '-', "{$courierCode}-{$service}") ?? "{$courierCode}-{$service}");

                $options[] = [
                    'id' => $id,
                    'courier_code' => $courierCode,
                    'courier_name' => self::COURIER_NAMES[$courierCode] ?? (string) ($row['name'] ?? strtoupper($courierCode)),
                    'service' => $service,
                    'description' => (string) ($row['description'] ?? ''),
                    'cost' => $cost,
                    'etd' => (string) ($row['etd'] ?? ''),
                ];
            }
        }

        if ($terminalErrorCode !== null) {
            $this->recordError($terminalErrorCode, (string) $terminalErrorMessage);
        }

        usort($options, static fn (array $a, array $b): int => $a['cost'] <=> $b['cost']);

        return $options;
    }

    /**
     * Calculate shipping options with explicit status (ok, stale_fallback, empty, error) and sanitized user message.
     */
    public function quoteAllCouriers(int $destination, int $weightGrams, ?int $origin = null): ShippingQuoteResult
    {
        $this->clearLastError();

        $originId = $origin ?? (int) config('services.rajaongkir.origin_id', 0);
        if ($originId <= 0) {
            return new ShippingQuoteResult(
                status: ShippingQuoteResult::STATUS_ERROR,
                options: [],
                weightGrams: $weightGrams,
                userMessage: 'Lokasi asal pengiriman belum dikonfigurasi. Silakan hubungi admin.',
                errorCode: 'invalid_origin',
            );
        }

        if ($destination <= 0) {
            return new ShippingQuoteResult(
                status: ShippingQuoteResult::STATUS_ERROR,
                options: [],
                weightGrams: $weightGrams,
                userMessage: 'Kota atau kecamatan tujuan pengiriman wajib dipilih.',
                errorCode: 'invalid_destination',
            );
        }

        if ($weightGrams <= 0) {
            return new ShippingQuoteResult(
                status: ShippingQuoteResult::STATUS_ERROR,
                options: [],
                weightGrams: 0,
                userMessage: 'Berat keranjang belanja tidak valid untuk perhitungan ongkos kirim.',
                errorCode: 'invalid_weight',
            );
        }

        $couriers = $this->activeCouriers();
        if ($couriers === []) {
            return new ShippingQuoteResult(
                status: ShippingQuoteResult::STATUS_EMPTY,
                options: [],
                weightGrams: $weightGrams,
                userMessage: 'Belum ada layanan kurir yang tersedia saat ini. Silakan hubungi admin.',
                errorCode: 'no_active_couriers',
            );
        }

        $options = [];
        $usedStale = false;
        $firstErrorCode = null;
        $firstErrorMessage = null;

        foreach ($couriers as $courier) {
            $courierCode = strtolower(trim($courier));
            if ($courierCode === '') {
                continue;
            }

            $rows = $this->shippingRateService->getRates(
                (string) $originId,
                (string) $destination,
                $weightGrams,
                $courierCode,
            );

            if ($this->shippingRateService->usedStaleFallback()) {
                $usedStale = true;
            }

            $courierErrorCode = $this->shippingRateService->lastErrorCode();
            if ($courierErrorCode !== null && $firstErrorCode === null) {
                $firstErrorCode = $courierErrorCode;
                $firstErrorMessage = $this->shippingRateService->lastErrorMessage();
            }

            if (in_array($courierErrorCode, ['rate_limited', 'unauthorized', 'service_unconfigured'], true)) {
                break;
            }

            foreach ($rows as $row) {
                $service = (string) ($row['service'] ?? '');
                $cost = (int) ($row['cost'] ?? 0);

                if ($service === '' || $cost <= 0) {
                    continue;
                }

                $id = strtolower(preg_replace('/\s+/', '-', "{$courierCode}-{$service}") ?? "{$courierCode}-{$service}");

                $options[] = [
                    'id' => $id,
                    'courier_code' => $courierCode,
                    'courier_name' => self::COURIER_NAMES[$courierCode] ?? (string) ($row['name'] ?? strtoupper($courierCode)),
                    'service' => $service,
                    'description' => (string) ($row['description'] ?? ''),
                    'cost' => $cost,
                    'etd' => (string) ($row['etd'] ?? ''),
                ];
            }
        }

        usort($options, static fn (array $a, array $b): int => $a['cost'] <=> $b['cost']);

        if ($options !== []) {
            if ($usedStale) {
                return new ShippingQuoteResult(
                    status: ShippingQuoteResult::STATUS_STALE_FALLBACK,
                    options: $options,
                    weightGrams: $weightGrams,
                    userMessage: 'Tarif pengiriman ditampilkan dari data cadangan sementara karena layanan ekspedisi sedang sibuk.',
                );
            }

            return new ShippingQuoteResult(
                status: ShippingQuoteResult::STATUS_OK,
                options: $options,
                weightGrams: $weightGrams,
            );
        }

        if ($firstErrorCode !== null) {
            $this->recordError($firstErrorCode, (string) $firstErrorMessage);

            return new ShippingQuoteResult(
                status: ShippingQuoteResult::STATUS_ERROR,
                options: [],
                weightGrams: $weightGrams,
                userMessage: (string) $firstErrorMessage,
                errorCode: $firstErrorCode,
            );
        }

        return new ShippingQuoteResult(
            status: ShippingQuoteResult::STATUS_EMPTY,
            options: [],
            weightGrams: $weightGrams,
            userMessage: 'Tidak ada layanan kurir yang tersedia untuk rute tujuan ini. Silakan pilih kecamatan lain atau hubungi admin.',
        );
    }

    /**
     * Resolve a single authoritative shipping option for the given cart destination and weight.
     *
     * @return array{id: string, courier_code: string, courier_name: string, service: string, description: string, cost: int, etd: string}|null
     */
    public function resolveShippingOption(int $destination, int $weightGrams, string $courier, string $service): ?array
    {
        $courierCode = strtolower(trim($courier));
        $normalizedService = trim($service);

        foreach ($this->calculateAllCouriers($destination, $weightGrams) as $option) {
            if ($option['courier_code'] === $courierCode && $option['service'] === $normalizedService) {
                return $option;
            }
        }

        return null;
    }

    /**
     * Retry only transient connection errors and 5xx responses (never retry 4xx / 429).
     */
    private static function shouldRetry(Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        return $exception instanceof RequestException && $exception->response->serverError();
    }

    /**
     * Parse RajaOngkir JSON response and record structured errors on failure.
     *
     * @param  array<string, mixed>  $context
     * @return array<int, array<string, mixed>>|null Null signals an upstream error (must NOT be cached).
     */
    private function extractResponseData(Response $response, string $operation, array $context = []): ?array
    {
        $payload = $response->json();
        $meta = is_array($payload) && is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
        $metaMessage = is_string($meta['message'] ?? null) ? $meta['message'] : null;

        if (! $response->successful()) {
            $status = $response->status();

            if ($status === 404 && $operation === 'searchDestinations') {
                return [];
            }

            $errorCode = match (true) {
                $status === 429 => 'rate_limited',
                $status === 401 || $status === 403 => 'unauthorized',
                default => 'api_error',
            };

            $friendlyMessage = match ($errorCode) {
                'rate_limited' => 'Layanan pencarian wilayah pengiriman sedang padat. Silakan coba beberapa saat lagi.',
                'unauthorized' => 'Layanan pencarian wilayah pengiriman sedang mengalami gangguan sementara.',
                default => 'Layanan pencarian wilayah pengiriman sedang mengalami gangguan sementara.',
            };

            $this->recordError($errorCode, $friendlyMessage);

            Log::error("Shipping destination {$operation} failed", [
                ...$context,
                'http_status' => $status,
                'error_code' => $errorCode,
                'api_message' => $metaMessage,
                'response_body' => $response->body(),
            ]);

            return null;
        }

        if (! is_array($payload)) {
            $this->recordError('api_error', 'Gagal memuat daftar wilayah pengiriman. Silakan coba lagi.');
            Log::error("Shipping destination {$operation} returned non-JSON payload", [
                ...$context,
                'response_body' => $response->body(),
            ]);

            return null;
        }

        $metaStatus = $meta['status'] ?? null;
        $data = $payload['data'] ?? null;

        if ($metaStatus !== 'success') {
            $this->recordError('api_error', 'Gagal memuat daftar wilayah pengiriman. Silakan coba lagi.');
            Log::error("Shipping destination {$operation} returned error meta status", [
                ...$context,
                'meta_status' => $metaStatus,
                'api_message' => $metaMessage,
            ]);

            return null;
        }

        if (! is_array($data)) {
            return [];
        }

        /** @var array<int, array<string, mixed>> $normalized */
        $normalized = array_values(array_filter($data, static fn (mixed $row): bool => is_array($row)));

        return $normalized;
    }

    private function clearLastError(): void
    {
        $this->lastErrorCode = null;
        $this->lastErrorMessage = null;
    }

    private function recordError(string $code, string $message): void
    {
        $this->lastErrorCode = $code;
        $this->lastErrorMessage = $message;
    }

    private function apiKey(): string
    {
        return trim((string) (config('services.rajaongkir.key') ?: config('services.rajaongkir.api_key', '')));
    }

    private function baseUrl(): string
    {
        $baseUrl = config('services.rajaongkir.base_url');

        if (! is_string($baseUrl) || trim($baseUrl) === '') {
            return 'https://rajaongkir.komerce.id/api/v1';
        }

        return rtrim(trim($baseUrl), '/');
    }
}
