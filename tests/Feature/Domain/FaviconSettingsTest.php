<?php

use App\Enums\UserRole;
use App\Filament\Pages\SiteSettingsPage;
use App\Models\SiteSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

test('favicon falls back to static assets in public/images/favicon when unset', function (): void {
    $setting = SiteSetting::current();

    expect($setting->favicon_path)->toBeNull();

    $url = $setting->faviconUrl();

    expect($url)
        ->toContain('/images/favicon/favicon.ico')
        ->toContain('?v=');

    expect(public_path('images/favicon/favicon.ico'))->toBeFile();

    expect(Filament::getPanel('admin')->getFavicon())
        ->toContain('/images/favicon/favicon.ico');
});

test('favicon uses the dynamic upload and admin panel reflects it', function (): void {
    SiteSetting::current()->update(['favicon_path' => 'branding/custom-favicon.png']);

    $url = SiteSetting::current()->faviconUrl();

    expect($url)
        ->toContain('branding/custom-favicon.png')
        ->toContain('?v=');

    expect(Filament::getPanel('admin')->getFavicon())->toBe($url);
});

test('saving the site settings page clears the settings cache', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    SiteSetting::current();
    expect(Cache::has(SiteSetting::CACHE_KEY))->toBeTrue();

    Livewire::test(SiteSettingsPage::class)
        ->fillForm(['store_name' => 'Karima Cache Bust'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Cache::has(SiteSetting::CACHE_KEY))->toBeFalse()
        ->and(SiteSetting::query()->first()?->store_name)->toBe('Karima Cache Bust');
});

test('storefront head exposes static multi-size favicon fallbacks', function (): void {
    $this->get('/id')
        ->assertOk()
        ->assertSee('images/favicon/favicon-32x32.png', false)
        ->assertSee('apple-touch-icon', false)
        ->assertSee('images/favicon/site.webmanifest', false);
});
