<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ShippingRateCache;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ShippingRateService
{
    /**
     * Weight is rounded up to this bucket so nearby weights share one cache entry.
     */
    private const int WEIGHT_BUCKET_GRAMS = 1000;

    private const int CACHE_TTL_DAYS = 14;

    private const int LOCK_TTL_SECONDS = 10;

    private const int LOCK_WAIT_SECONDS = 5;

    private const int HTTP_TIMEOUT_SECONDS = 8;

    private const int HTTP_RETRIES = 2;

    private ?string $lastErrorCode = null;

    private ?string $lastErrorMessage = null;

    public function lastErrorCode(): ?string
    {
        return $this->lastErrorCode;
    }

    public function lastErrorMessage(): ?string
    {
        return $this->lastErrorMessage;
    }

    /**
     * Resolve shipping rates through driver cache, database cache, then API.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRates(string $originId, string $destinationId, int $rawWeightGrams, string $courier): array
    {
        $this->lastErrorCode = null;
        $this->lastErrorMessage = null;

        if ($this->apiKey() === '') {
            $this->recordError('missing_api_key', 'RajaOngkir API key belum dikonfigurasi.');

            return [];
        }

        $origin = trim($originId);
        $destination = trim($destinationId);
        $courierCode = strtolower(trim($courier));
        $weightGrams = self::normalizeWeight($rawWeightGrams);
        $cacheKey = self::cacheKey($origin, $destination, $weightGrams, $courierCode);

        /** @var array<int, array<string, mixed>>|null $rates */
        $rates = Cache::get($cacheKey);
        if (is_array($rates)) {
            return $rates;
        }

        $record = ShippingRateCache::query()
            ->where('cache_key', $cacheKey)
            ->where('expires_at', '>', now())
            ->first();

        if ($record instanceof ShippingRateCache) {
            $rates = $record->payload ?? [];
            Cache::put($cacheKey, $rates, self::cacheTtl());

            return $rates;
        }

        try {
            /** @var array<int, array<string, mixed>>|null $rates */
            $rates = Cache::lock("lock:{$cacheKey}", self::LOCK_TTL_SECONDS)
                ->block(self::LOCK_WAIT_SECONDS, function () use ($cacheKey, $origin, $destination, $weightGrams, $courierCode): ?array {
                    // Re-check under the lock: another request may have refilled the cache meanwhile.
                    /** @var array<int, array<string, mixed>>|null $cached */
                    $cached = Cache::get($cacheKey);
                    if (is_array($cached)) {
                        return $cached;
                    }

                    return $this->fetchAndStore($cacheKey, $origin, $destination, $weightGrams, $courierCode);
                });
        } catch (LockTimeoutException) {
            // Another request holds the lock past the wait window: serve stale data instead of queuing.
            $rates = $this->staleFallback($cacheKey, $courierCode);
        }

        return $rates ?? [];
    }

    /**
     * Round weight up to the next 1.000 gram bucket (minimum 1.000 grams).
     */
    public static function normalizeWeight(int $rawWeightGrams): int
    {
        return (int) ceil(max(1, $rawWeightGrams) / self::WEIGHT_BUCKET_GRAMS) * self::WEIGHT_BUCKET_GRAMS;
    }

    public static function cacheKey(string $originId, string $destinationId, int $weightGrams, string $courier): string
    {
        return implode(':', [
            'shipping',
            'rates',
            'v1',
            trim($originId),
            trim($destinationId),
            (string) $weightGrams,
            strtolower(trim($courier)),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function fetchAndStore(string $cacheKey, string $origin, string $destination, int $weightGrams, string $courierCode): ?array
    {
        $response = $this->requestRates($origin, $destination, $weightGrams, $courierCode);

        if ($response instanceof Response && $response->successful()) {
            $rates = $this->extractRates($response);

            if ($rates !== null && $rates !== []) {
                $this->store($cacheKey, $origin, $destination, $weightGrams, $courierCode, $rates);

                return $rates;
            }

            if ($rates === []) {
                // Valid "no service" answer: return it without locking the empty result in cache.
                return [];
            }

            $this->recordError('api_error', $this->metaMessage($response) ?? 'Permintaan ke RajaOngkir gagal.');

            return $this->staleFallback($cacheKey, $courierCode);
        }

        $this->recordUpstreamError($response, $courierCode);

        return $this->staleFallback($cacheKey, $courierCode);
    }

    private function requestRates(string $origin, string $destination, int $weightGrams, string $courierCode): ?Response
    {
        try {
            return Http::asForm()
                ->withHeaders(['key' => $this->apiKey()])
                ->baseUrl((string) config('services.rajaongkir.base_url'))
                ->timeout(self::HTTP_TIMEOUT_SECONDS)
                ->retry(self::HTTP_RETRIES, 300, when: self::shouldRetry(...), throw: false)
                ->post('/calculate/domestic-cost', [
                    'origin' => $origin,
                    'destination' => $destination,
                    'weight' => $weightGrams,
                    'courier' => $courierCode,
                ]);
        } catch (ConnectionException $e) {
            Log::warning("ShippingRateService getRates ({$courierCode}) connection error", [
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @return array<int, array<string, mixed>>|null Null signals an upstream error (must NOT be cached).
     */
    private function extractRates(Response $response): ?array
    {
        $payload = $response->json();

        if (! is_array($payload)) {
            return null;
        }

        $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];

        if (($meta['status'] ?? null) !== 'success') {
            return null;
        }

        $data = $payload['data'] ?? null;

        if (! is_array($data)) {
            return [];
        }

        return array_values(array_filter($data, static fn (mixed $row): bool => is_array($row)));
    }

    /**
     * @param  array<int, array<string, mixed>>  $rates
     */
    private function store(string $cacheKey, string $origin, string $destination, int $weightGrams, string $courierCode, array $rates): void
    {
        ShippingRateCache::query()->updateOrCreate(
            ['cache_key' => $cacheKey],
            [
                'origin_id' => $origin,
                'destination_id' => $destination,
                'weight_grams' => $weightGrams,
                'courier' => $courierCode,
                'payload' => $rates,
                'expires_at' => now()->addDays(self::CACHE_TTL_DAYS),
            ],
        );

        Cache::put($cacheKey, $rates, self::cacheTtl());
    }

    /**
     * Return an expired database record when the API is unavailable, so checkout does not stall.
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function staleFallback(string $cacheKey, string $courierCode): ?array
    {
        $stale = ShippingRateCache::query()->where('cache_key', $cacheKey)->first();

        if (! $stale instanceof ShippingRateCache) {
            return null;
        }

        // Stale data keeps checkout alive, so the upstream error must not trigger a short-circuit upstream.
        $this->lastErrorCode = null;
        $this->lastErrorMessage = null;

        Log::warning("ShippingRateService getRates ({$courierCode}) served stale fallback", [
            'cache_key' => $cacheKey,
            'expires_at' => $stale->expires_at->toIso8601String(),
        ]);

        return $stale->payload ?? [];
    }

    private function recordUpstreamError(?Response $response, string $courierCode): void
    {
        if ($response === null) {
            $this->recordError('connection_error', 'Tidak dapat terhubung ke layanan RajaOngkir.');

            return;
        }

        $status = $response->status();

        $errorCode = match (true) {
            $status === 429 => 'rate_limited',
            $status === 401 || $status === 403 => 'unauthorized',
            default => 'api_error',
        };

        $friendlyMessage = match ($errorCode) {
            'rate_limited' => 'Kuota harian API RajaOngkir telah tercapai. Silakan coba lagi nanti.',
            'unauthorized' => 'API key RajaOngkir tidak valid atau tidak memiliki akses.',
            default => 'Layanan RajaOngkir sedang mengalami gangguan.',
        };

        $this->recordError($errorCode, $friendlyMessage);

        Log::warning("ShippingRateService getRates ({$courierCode}) upstream error", [
            'http_status' => $status,
            'error_code' => $errorCode,
            'api_message' => $this->metaMessage($response),
        ]);
    }

    private function metaMessage(Response $response): ?string
    {
        $payload = $response->json();
        $meta = is_array($payload) && is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
        $message = $meta['message'] ?? null;

        return is_string($message) ? $message : null;
    }

    private function recordError(string $code, string $message): void
    {
        $this->lastErrorCode = $code;
        $this->lastErrorMessage = $message;
    }

    private function apiKey(): string
    {
        $key = config('services.rajaongkir.key') ?: config('services.rajaongkir.api_key');

        return is_string($key) ? trim($key) : '';
    }

    private static function cacheTtl(): \DateTimeInterface
    {
        return now()->addDays(self::CACHE_TTL_DAYS);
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
}
