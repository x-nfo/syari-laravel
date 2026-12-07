<?php

use App\Enums\UserRole;
use App\Models\SiteSetting;
use App\Models\User;

test('storefront stays public and returns 200 while under construction is inactive', function (): void {
    SiteSetting::current()->update(['under_construction' => false]);

    $this->get('/id')->assertOk();
    $this->get('/id/under-construction')->assertOk();
});

test('under construction returns 503 with Retry-After and renders the maintenance page', function (): void {
    SiteSetting::current()->update([
        'under_construction' => true,
        'countdown_date' => now()->addHours(2),
        'maintenance_title' => 'Segera Hadir',
        'maintenance_title_en' => 'Coming Soon',
    ]);

    $this->get('/id')->assertRedirect('/id/under-construction');

    $response = $this->get('/id/under-construction')
        ->assertStatus(503)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn ($page) => $page
            ->component('storefront/under-construction')
            ->where('maintenanceTitle', 'Segera Hadir'));

    $retryAfter = (int) $response->headers->get('Retry-After');
    expect($retryAfter)->toBeGreaterThan(7000)->toBeLessThanOrEqual(7200);
});

test('retry after falls back to one hour when no launch date is configured', function (): void {
    SiteSetting::current()->update([
        'under_construction' => true,
        'countdown_date' => null,
    ]);

    $this->get('/id/under-construction')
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

    $this->get('/en/under-construction')
        ->assertStatus(503)
        ->assertInertia(fn ($page) => $page
            ->component('storefront/under-construction')
            ->where('maintenanceTitle', 'Coming Soon')
            ->where('locale', 'en'));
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

    $this->get('/id')->assertRedirect('/id/under-construction');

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

    $this->get('/id/under-construction', ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location');
});
