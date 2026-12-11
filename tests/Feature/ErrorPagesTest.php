<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

test('web request returning 404 renders custom inertia error page', function (): void {
    $response = $this->get('/halaman-yang-tidak-pernah-ada-404');

    $response
        ->assertStatus(404)
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/error')
            ->where('status', 404)
            ->where('retryAfter', null)
        );
});

test('web request exceeding track-order throttle renders custom 429 inertia page', function (): void {
    for ($i = 0; $i < 5; $i++) {
        $this->post('/id/track-order', [
            'order_code' => 'KRM-TEST-429',
            'email' => 'customer@example.com',
        ]);
    }

    $response = $this->post('/id/track-order', [
        'order_code' => 'KRM-TEST-429',
        'email' => 'customer@example.com',
    ]);

    $response
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/error')
            ->where('status', 429)
            ->where('retryAfter', fn ($value): bool => is_int($value) && $value >= 0)
        );
});

test('inertia request exceeding track-order throttle renders custom 429 inertia page', function (): void {
    for ($i = 0; $i < 5; $i++) {
        $this->withHeaders(['X-Inertia' => 'true'])->post('/id/track-order', [
            'order_code' => 'KRM-INERTIA-429',
            'email' => 'customer@example.com',
        ]);
    }

    $response = $this->withHeaders(['X-Inertia' => 'true'])->post('/id/track-order', [
        'order_code' => 'KRM-INERTIA-429',
        'email' => 'customer@example.com',
    ]);

    $response
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'errors/error')
        ->assertJsonPath('props.status', 429)
        ->assertJsonStructure([
            'component',
            'props' => ['status', 'retryAfter'],
        ]);
});

test('pure json request exceeding throttle returns structured indonesian 429 json', function (): void {
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/id/track-order', [
            'order_code' => 'KRM-JSON-429',
            'email' => 'customer@example.com',
        ]);
    }

    $response = $this->postJson('/id/track-order', [
        'order_code' => 'KRM-JSON-429',
        'email' => 'customer@example.com',
    ]);

    $response
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJsonStructure([
            'message',
            'status',
            'retry_after',
        ])
        ->assertJson([
            'status' => 429,
            'message' => 'Terlalu banyak permintaan. Silakan tunggu beberapa saat sebelum mencoba kembali.',
        ]);
});

test('web request encountering 500 renders custom inertia error page', function (): void {
    Route::middleware('web')->get('/_test/error-500', function (): never {
        throw new RuntimeException('Simulated server failure');
    });

    $response = $this->get('/_test/error-500');

    $response
        ->assertStatus(500)
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/error')
            ->where('status', 500)
            ->where('retryAfter', null)
        );
});

test('web request encountering 503 renders custom inertia error page', function (): void {
    Route::middleware('web')->get('/_test/error-503', function (): never {
        abort(503);
    });

    $response = $this->get('/_test/error-503');

    $response
        ->assertStatus(503)
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/error')
            ->where('status', 503)
            ->where('retryAfter', null)
        );
});
