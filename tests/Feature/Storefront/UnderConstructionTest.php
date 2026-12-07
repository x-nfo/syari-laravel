<?php

use App\Enums\UserRole;
use App\Models\SiteSetting;
use App\Models\User;

test('storefront stays public and returns 200 while under construction is inactive', function (): void {
    SiteSetting::current()->update(['under_construction' => false]);

    $this->get('/id')->assertOk();
    $this->get('/id/under-construction')->assertOk();
});

test('under construction serves 503 at the requested url without redirecting', function (): void {
    SiteSetting::current()->update([
        'under_construction' => true,
        'countdown_date' => now()->addHours(2),
        'maintenance_title' => 'Segera Hadir',
        'maintenance_title_en' => 'Coming Soon',
    ]);

    $response = $this->get('/id')
        ->assertStatus(503)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('Segera Hadir');

    $retryAfter = (int) $response->headers->get('Retry-After');
    expect($retryAfter)->toBeGreaterThan(7000)->toBeLessThanOrEqual(7200);

    // Deep links also render the maintenance page on their own URL.
    $this->get('/id/products/whatever')->assertStatus(503)->assertSee('Segera Hadir');
});

test('retry after falls back to one hour when no launch date is configured', function (): void {
    SiteSetting::current()->update([
        'under_construction' => true,
        'countdown_date' => null,
    ]);

    $this->get('/id')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '3600');
});

test('english copy is served for the en locale and falls back safely', function (): void {
    SiteSetting::current()->update([
        'under_construction' => true,
        'maintenance_title' => 'Segera Hadir',
        'maintenance_title_en' => 'Coming Soon',
        'maintenance_message' => null,
        'maintenance_message_en' => null,
    ]);

    $this->get('/en')
        ->assertStatus(503)
        ->assertSee('Coming Soon')
        ->assertSee('lang="en"', false);
});

test('authenticated admin bypasses maintenance and reaches the panel', function (): void {
    SiteSetting::current()->update(['under_construction' => true]);

    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($admin)->get('/id')->assertOk();
    $this->actingAs($admin)->get('/admin')->assertOk();
});

test('preview token bypass works and is remembered in a cookie', function (): void {
    config()->set('services.karima.preview_token', 'rahasia-preview');

    SiteSetting::current()->update(['under_construction' => true]);

    $this->get('/id')->assertStatus(503);

    $this->get('/id?preview_token=rahasia-preview')
        ->assertOk()
        ->assertCookie('karima_preview');
});

test('auth alias routes remain reachable while the storefront is closed', function (): void {
    SiteSetting::current()->update(['under_construction' => true]);

    $this->get('/id/sign-in')->assertRedirect('/login');
});

test('inertia xhr visits are upgraded to a full page visit instead of an error modal', function (): void {
    SiteSetting::current()->update(['under_construction' => true]);

    $this->get('/id', ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location');
});
