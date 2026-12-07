<?php

declare(strict_types=1);

use App\Models\ShippingRateCache;
use App\Services\RajaOngkirService;
use App\Services\ShippingRateService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * @return array<string, mixed>
 */
function shippingRatesPayload(): array
{
    return [
        'meta' => [
            'message' => 'Success Calculate Domestic Shipping cost',
            'code' => 200,
            'status' => 'success',
        ],
        'data' => [
            [
                'name' => 'JNE',
                'code' => 'jne',
                'service' => 'REG',
                'description' => 'Reguler',
                'cost' => 18000,
                'etd' => '2-3 hari',
            ],
        ],
    ];
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('services.rajaongkir.key', 'test-api-key');
    config()->set('services.rajaongkir.base_url', 'https://rajaongkir.komerce.id/api/v1');
    Cache::flush();
});

test('second identical request is served from cache without an extra API hit', function (): void {
    Http::fake([
        'rajaongkir.komerce.id/*' => Http::response(shippingRatesPayload(), 200),
    ]);

    $service = new ShippingRateService;

    $first = $service->getRates('100', '200', 1000, 'jne');
    $second = $service->getRates('100', '200', 1000, 'jne');

    expect($first)->toBe($second)
        ->and($first)->toHaveCount(1)
        ->and($first[0])->toHaveKey('service', 'REG');

    Http::assertSentCount(1);
});

test('weights within the same 1.000 gram bucket share one cache key', function (): void {
    expect(ShippingRateService::normalizeWeight(1200))->toBe(2000)
        ->and(ShippingRateService::normalizeWeight(1800))->toBe(2000)
        ->and(ShippingRateService::cacheKey('100', '200', 2000, 'jne'))
        ->toBe(ShippingRateService::cacheKey('100', '200', 2000, 'jne'));

    Http::fake([
        'rajaongkir.komerce.id/*' => Http::response(shippingRatesPayload(), 200),
    ]);

    $service = new ShippingRateService;

    $service->getRates('100', '200', 1200, 'jne');
    $service->getRates('100', '200', 1800, 'jne');

    Http::assertSentCount(1);
});

test('stale database cache is returned when the API answers with a server error', function (): void {
    Http::fake([
        'rajaongkir.komerce.id/*' => Http::response(shippingRatesPayload(), 200),
    ]);

    $service = new ShippingRateService;

    $rates = $service->getRates('100', '200', 1000, 'jne');
    expect($rates)->toHaveCount(1);

    // Replicate a cold driver cache and an expired database record, then fail the upstream API.
    Cache::flush();
    ShippingRateCache::query()->update(['expires_at' => now()->subDay()]);

    Http::fake([
        'rajaongkir.komerce.id/*' => Http::response(['meta' => ['status' => 'error', 'message' => 'down']], 500),
    ]);

    $fallback = $service->getRates('100', '200', 1000, 'jne');

    expect($fallback)->toBe($rates);
    Http::assertSentCount(1); // Non-throwing client does not retry on HTTP 5xx.
});

test('a fresh database record backfills the driver cache without hitting the API', function (): void {
    Http::fake([
        'rajaongkir.komerce.id/*' => Http::response(shippingRatesPayload(), 200),
    ]);

    $service = new ShippingRateService;

    // Prime the database layer, then drop the driver cache so only the DB row remains.
    $service->getRates('100', '200', 1000, 'jne');
    Cache::flush();

    $rates = $service->getRates('100', '200', 1000, 'jne');

    expect($rates)->toHaveCount(1);
    Http::assertSentCount(1);
});

test('rajaongkir calculateAllCouriers shares one cached rate per courier across weight buckets', function (): void {
    config()->set('services.rajaongkir.couriers', ['jne']);

    Http::fake([
        'rajaongkir.komerce.id/*' => Http::response(shippingRatesPayload(), 200),
    ]);

    $service = app(RajaOngkirService::class);

    $options300 = $service->calculateAllCouriers(12345, 300);
    $options900 = $service->calculateAllCouriers(12345, 900);

    expect($options300)->toHaveCount(1)
        ->and($options300[0])->toHaveKey('service', 'REG')
        ->and($options900)->toBe($options300);

    Http::assertSentCount(1);

    $cache = ShippingRateCache::query()->where('courier', 'jne')->first();
    expect($cache)->not->toBeNull()
        ->and($cache->weight_grams)->toBe(1000)
        ->and($cache->origin_id)->toBe('6186')
        ->and($cache->destination_id)->toBe('12345');
});
