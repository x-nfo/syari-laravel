<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PermissionName;
use App\Enums\UserRole;
use App\Models\ShippingRateCache;
use App\Models\User;
use Filament\Notifications\Notification;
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

    private const int LOCK_WAIT_SECONDS = 4;

    private const int HTTP_TIMEOUT_SECONDS = 5;

    private const int HTTP_RETRIES = 1;

    private const int FAILURE_THRESHOLD = 3;

    private const int FAILURE_WINDOW_SECONDS = 600;

    private const int ADMIN_ALERT_COOLDOWN_SECONDS = 900;

    private ?string $lastErrorCode = null;

    private ?string $lastErrorMessage = null;

    private bool $usedStaleFallback = false;

    public function lastErrorCode(): ?string
    {
        return $this->lastErrorCode;
    }

    public function lastErrorMessage(): ?string
    {
        return $this->lastErrorMessage;
    }

    public function usedStaleFallback(): bool
    {
        return $this->usedStaleFallback;
    }

    /**
     * Resolve shipping rates through driver cache, database cache, then external shipping API.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRates(string $originId, string $destinationId, int $rawWeightGrams, string $courier): array
    {
        $this->lastErrorCode = null;
        $this->lastErrorMessage = null;
        $this->usedStaleFallback = false;

        if ($this->apiKey() === '') {
            Log::error('ShippingRateService missing API key configuration', [
                'courier' => $courier,
            ]);
            $this->recordError(
                'service_unconfigured',
                'Layanan perhitungan ongkos kirim belum tersedia. Silakan hubungi admin untuk konfirmasi ongkir.',
            );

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
        } catch (LockTimeoutException $e) {
            Log::warning('ShippingRateService cache lock timeout', [
                'cache_key' => $cacheKey,
                'courier' => $courierCode,
                'exception' => $e->getMessage(),
            ]);

            $rates = $this->staleFallback($cacheKey, $courierCode, 'lock_timeout');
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

            Log::error('ShippingRateService invalid payload structure', [
                'courier' => $courierCode,
                'origin' => $origin,
                'destination' => $destination,
                'weight_grams' => $weightGrams,
                'http_status' => $response->status(),
                'body' => $response->body(),
            ]);

            $this->recordFailureAndMaybeAlert('invalid_response', $courierCode);
            $this->recordError(
                'upstream_unavailable',
                'Layanan cek ongkos kirim sedang mengalami gangguan. Silakan coba lagi atau hubungi admin.',
            );

            return $this->staleFallback($cacheKey, $courierCode, 'invalid_response');
        }

        $errorCode = $this->recordUpstreamError($response, $courierCode, $origin, $destination, $weightGrams);
        $this->recordFailureAndMaybeAlert($errorCode, $courierCode);

        return $this->staleFallback($cacheKey, $courierCode, $errorCode);
    }

    private function requestRates(string $origin, string $destination, int $weightGrams, string $courierCode): ?Response
    {
        try {
            return Http::asForm()
                ->withHeaders(['key' => $this->apiKey()])
                ->baseUrl((string) config('services.rajaongkir.base_url'))
                ->connectTimeout(3)
                ->timeout(self::HTTP_TIMEOUT_SECONDS)
                ->retry(self::HTTP_RETRIES, 250, when: self::shouldRetry(...), throw: false)
                ->post('/calculate/domestic-cost', [
                    'origin' => $origin,
                    'destination' => $destination,
                    'weight' => $weightGrams,
                    'courier' => $courierCode,
                ]);
        } catch (ConnectionException $e) {
            Log::error('ShippingRateService connection exception', [
                'courier' => $courierCode,
                'origin' => $origin,
                'destination' => $destination,
                'weight_grams' => $weightGrams,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return null;
        } catch (RequestException $e) {
            Log::error('ShippingRateService request exception', [
                'courier' => $courierCode,
                'origin' => $origin,
                'destination' => $destination,
                'weight_grams' => $weightGrams,
                'http_status' => $e->response->status(),
                'body' => $e->response->body(),
                'message' => $e->getMessage(),
            ]);

            return $e->response;
        } catch (Throwable $e) {
            Log::error('ShippingRateService unexpected exception', [
                'courier' => $courierCode,
                'origin' => $origin,
                'destination' => $destination,
                'weight_grams' => $weightGrams,
                'exception' => $e::class,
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
    private function staleFallback(string $cacheKey, string $courierCode, string $reason): ?array
    {
        $stale = ShippingRateCache::query()->where('cache_key', $cacheKey)->first();

        if (! $stale instanceof ShippingRateCache) {
            return null;
        }

        $this->usedStaleFallback = true;
        $this->lastErrorCode = null;
        $this->lastErrorMessage = null;

        Log::warning('ShippingRateService served stale fallback cache', [
            'courier' => $courierCode,
            'cache_key' => $cacheKey,
            'reason' => $reason,
            'expired_at' => $stale->expires_at->toIso8601String(),
        ]);

        $this->notifyAdminsIfNeeded(
            title: 'Sistem Ongkir Beralih ke Mode Tarif Cadangan',
            body: "Layanan ekspedisi gagal diakses ({$reason}). Sistem menggunakan cache tarif lama untuk menjaga proses checkout.",
            dedupeKey: 'shipping:alert:stale_fallback',
            isDanger: false,
        );

        return $stale->payload ?? [];
    }

    private function recordUpstreamError(
        ?Response $response,
        string $courierCode,
        string $origin,
        string $destination,
        int $weightGrams,
    ): string {
        if ($response === null) {
            $this->recordError(
                'connection_error',
                'Layanan cek ongkos kirim sedang sibuk atau lambat merespons. Silakan coba lagi atau hubungi admin untuk perhitungan manual.',
            );

            return 'connection_error';
        }

        $status = $response->status();

        $errorCode = match (true) {
            $status === 429 => 'rate_limited',
            $status === 401 || $status === 403 => 'unauthorized',
            $status >= 500 => 'upstream_unavailable',
            default => 'api_error',
        };

        $sanitizedMessage = match ($errorCode) {
            'rate_limited' => 'Layanan cek ongkos kirim sedang padat. Silakan coba beberapa saat lagi atau hubungi admin untuk konfirmasi ongkir.',
            'unauthorized', 'upstream_unavailable', 'api_error' => 'Layanan cek ongkos kirim sedang mengalami gangguan sementara. Silakan coba lagi atau hubungi admin.',
        };

        $this->recordError($errorCode, $sanitizedMessage);

        Log::error('ShippingRateService upstream HTTP error', [
            'courier' => $courierCode,
            'origin' => $origin,
            'destination' => $destination,
            'weight_grams' => $weightGrams,
            'http_status' => $status,
            'error_code' => $errorCode,
            'response_body' => $response->body(),
        ]);

        return $errorCode;
    }

    private function recordFailureAndMaybeAlert(string $errorCode, string $courierCode): void
    {
        $counterKey = 'shipping:failures:count';
        $failures = (int) Cache::get($counterKey, 0) + 1;
        Cache::put($counterKey, $failures, self::FAILURE_WINDOW_SECONDS);

        if ($failures < self::FAILURE_THRESHOLD) {
            return;
        }

        $this->notifyAdminsIfNeeded(
            title: 'Gangguan Berulang pada Layanan Cek Ongkir',
            body: "Terjadi {$failures} kali kegagalan berturut-turut dalam 10 menit terakhir (kode: {$errorCode}, kurir: {$courierCode}). Periksa log server.",
            dedupeKey: "shipping:alert:repeated:{$errorCode}",
            isDanger: true,
        );
    }

    private function notifyAdminsIfNeeded(string $title, string $body, string $dedupeKey, bool $isDanger): void
    {
        if (! Cache::add($dedupeKey, true, self::ADMIN_ALERT_COOLDOWN_SECONDS)) {
            return;
        }

        $admins = User::query()
            ->where('role', UserRole::Admin)
            ->get();

        $authorized = $admins->filter(static function (User $user): bool {
            return $user->hasPermission(PermissionName::ShippingView)
                || $user->hasPermission(PermissionName::ShippingUpdate);
        });

        $recipients = $authorized->isNotEmpty() ? $authorized : $admins;

        if ($recipients->isEmpty()) {
            return;
        }

        $notification = Notification::make()
            ->title($title)
            ->body($body);

        if ($isDanger) {
            $notification->danger();
        } else {
            $notification->warning();
        }

        $notification->sendToDatabase($recipients);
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
