<?php

use Inertia\Testing\AssertableInertia as Assert;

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
            ->component('errors/429')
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
        ->assertJsonPath('component', 'errors/429')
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
