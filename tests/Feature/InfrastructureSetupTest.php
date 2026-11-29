<?php

use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoApiTransport;

test('brevo mail transport is registered and resolves', function (): void {
    config()->set('services.brevo.key', 'test-brevo-api-key');

    $mailer = Mail::mailer('brevo');

    expect($mailer->getSymfonyTransport())->toBeInstanceOf(BrevoApiTransport::class);
});

test('cloudflare r2 disk and karima services are configured', function (): void {
    expect(config('filesystems.disks.r2.driver'))->toBe('s3')
        ->and(config('filesystems.disks.r2.region'))->toBe('auto')
        ->and(config('filesystems.disks.r2.use_path_style_endpoint'))->toBeTrue()
        ->and(config('inertia.ssr.enabled'))->toBeTrue()
        ->and(config('services.rajaongkir.origin_id'))->toBeInt()->toBeGreaterThan(0)
        ->and(config('services.karima.bank_account_number'))->toBeString()->not->toBeEmpty();
});

test('filament admin login page is accessible', function (): void {
    $this->get('/admin/login')->assertOk();
});
