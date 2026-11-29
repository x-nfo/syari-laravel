<?php

use App\Services\VerificationHarnessService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

test('verification harness invariants gate passes on karima codebase and persists json report', function (): void {
    $this->artisan('karima:verify', [
        '--only' => 'invariants',
        '--json' => true,
    ])->assertSuccessful();

    $reportPath = storage_path('app/harness/last-run.json');
    expect(File::exists($reportPath))->toBeTrue();

    /** @var array<string, mixed> $report */
    $report = json_decode(File::get($reportPath), true);
    expect($report['passed'])->toBeTrue()
        ->and($report['summary']['total'])->toBe(1)
        ->and($report['summary']['passed'])->toBe(1)
        ->and($report['gates'][0]['name'])->toBe('invariants')
        ->and($report['gates'][0]['status'])->toBe('passed');
});

test('verification harness live-smoke gate validates healthy endpoints and detects server exceptions', function (): void {
    Http::fake([
        'http://karima.test/id' => Http::response('<!DOCTYPE html><html><body>KARIMA</body></html>', 200),
        'http://karima.test/en' => Http::response('<!DOCTYPE html><html><body>KARIMA</body></html>', 200),
        'http://karima.test/id/collections/all' => Http::response('<!DOCTYPE html><html><body>All</body></html>', 200),
        'http://karima.test/id/contact' => Http::response('<!DOCTYPE html><html><body>Contact</body></html>', 200),
        'http://karima.test/sitemap.xml' => Http::response('<?xml version="1.0"?><urlset></urlset>', 200),
        'http://karima.test/admin/login' => Http::response('<!DOCTYPE html><html><title>Karima Syari</title></html>', 200),
    ]);

    $service = app(VerificationHarnessService::class);
    $healthy = $service->checkLiveSmoke('http://karima.test');
    expect($healthy['status'])->toBe('passed')
        ->and($healthy['diagnostics'])->toBe([]);

    // Simulate a broken endpoint returning HTTP 500 or __PHP_Incomplete_Class
    Http::fake([
        'http://broken.test/id' => Http::response('Return value must be of type SiteSetting, __PHP_Incomplete_Class returned', 200),
        'http://broken.test/*' => Http::response('Server Error', 500),
    ]);

    $broken = $service->checkLiveSmoke('http://broken.test');
    expect($broken['status'])->toBe('failed')
        ->and($broken['diagnostics'])->not->toBeEmpty()
        ->and($broken['remediation_hint'])->not->toBeNull();
});
