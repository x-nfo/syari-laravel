<?php

use App\Enums\UserRole;
use App\Filament\Pages\SiteSettingsPage;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

test('single site settings page saves store settings, normalizes whatsapp, invalidates cache, logs activity, and syncs to storefront', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'name' => 'Admin Karima']);
    $this->actingAs($admin);

    // Prime cache with initial settings
    $initial = SiteSetting::current();
    expect(Cache::has(SiteSetting::CACHE_KEY))->toBeTrue();

    // Direct GET opens the singleton settings page with 5 tabs (no CRUD list/create)
    $this->get('/admin/site-settings')
        ->assertOk()
        ->assertSee('Umum &amp; Branding', false)
        ->assertSee('Pembayaran (Bank Transfer)')
        ->assertSee('Kontak &amp; Sosial Media', false)
        ->assertSee('Status &amp; Maintenance', false)
        ->assertSee('SEO &amp; Tracking', false);

    // Save updated settings through Livewire SiteSettingsPage
    Livewire::test(SiteSettingsPage::class)
        ->fillForm([
            'store_name' => 'Karima Syari Boutique',
            'store_tagline_id' => 'Busana syari premium untuk muslimah modern.',
            'store_tagline_en' => 'Premium syari wear for modern muslimah.',
            'announcement_enabled' => true,
            'announcement_text_id' => 'Ramadhan Sale — Diskon Hingga 30%',
            'announcement_text_en' => 'Ramadhan Sale — Up to 30% Off',
            'announcement_url' => '/id/collections/all',
            'bank_name' => 'Bank Syariah Indonesia (BSI)',
            'bank_account_number' => '7106130177',
            'bank_account_holder' => 'Karina Purbasari',
            'payment_expiry_hours' => 12,
            'payment_instructions_id' => 'Transfer sesuai nominal hingga digit terakhir.',
            'admin_email' => 'ops@karimasyari.com',
            'contact_whatsapp' => '0812-3456-7890',
            'cs_hours' => 'Senin – Sabtu, 09.00 – 17.00 WIB',
            'store_address' => 'Jl. Kemang Raya, Jakarta Selatan',
            'instagram_url' => 'https://instagram.com/karimasyari',
            'tiktok_url' => 'https://tiktok.com/@karimasyari',
            'under_construction' => false,
            'seo_meta_title' => 'Karima Syari — Modest Fashion',
            'seo_meta_description' => 'Koleksi gamis dan abaya syari elegan.',
            'google_analytics_id' => 'G-KARIMA1234',
            'meta_pixel_id' => '123456789012345',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Pengaturan toko berhasil disimpan');

    // Cache was invalidated and SiteSetting::current() reflects all updates immediately
    $fresh = SiteSetting::current();
    expect($fresh->id)->toBe($initial->id)
        ->and($fresh->store_name)->toBe('Karima Syari Boutique')
        ->and($fresh->payment_expiry_hours)->toBe(12)
        ->and($fresh->contact_whatsapp)->toBe('6281234567890')
        ->and($fresh->whatsappUrl())->toBe('https://wa.me/6281234567890')
        ->and(SiteSetting::query()->count())->toBe(1);

    // Activity log recorded the update with the admin causer
    $activity = Activity::query()
        ->where('log_name', 'site_settings')
        ->latest('id')
        ->first();

    expect($activity)->not->toBeNull()
        ->and($activity?->causer_id)->toBe($admin->id);

    // Storefront shares dynamic settings & injects SEO/GA4/Pixel in HTML head
    $this->get('/id')
        ->assertOk()
        ->assertSee('G-KARIMA1234')
        ->assertSee('123456789012345')
        ->assertSee('Koleksi gamis dan abaya syari elegan.')
        ->assertInertia(fn ($page) => $page
            ->where('siteSettings.store_name', 'Karima Syari Boutique')
            ->where('siteSettings.announcement_text', 'Ramadhan Sale — Diskon Hingga 30%')
            ->where('siteSettings.payment_expiry_hours', 12)
            ->where('siteSettings.whatsapp_url', 'https://wa.me/6281234567890')
            ->where('siteSettings.footer_logo_url', null)
            ->where('siteSettings.logo_white_url', null)
            ->where('siteSettings.instagram_url', 'https://instagram.com/karimasyari'));
});

test('white header logo prefers its own upload and falls back to the colored header logo', function (): void {
    $settings = SiteSetting::current();

    $settings->update([
        'logo_path' => 'branding/header-logo.svg',
        'logo_white_path' => null,
    ]);

    expect($settings->fresh()->logoWhiteUrl())->toEndWith('branding/header-logo.svg');

    $settings->update([
        'logo_white_path' => 'branding/header-logo-white.svg',
    ]);

    expect($settings->fresh()->logoWhiteUrl())->toEndWith('branding/header-logo-white.svg');
});

test('footer logo prefers its own upload and falls back to the header logo', function (): void {
    $settings = SiteSetting::current();

    $settings->update([
        'logo_path' => 'branding/header-logo.svg',
        'footer_logo_path' => null,
    ]);

    expect($settings->fresh()->footerLogoUrl())->toEndWith('branding/header-logo.svg');

    $settings->update([
        'footer_logo_path' => 'branding/footer-logo-white.svg',
    ]);

    expect($settings->fresh()->footerLogoUrl())->toEndWith('branding/footer-logo-white.svg');
});

test('site settings cache stores plain array and hydrates cleanly with serializable_classes disabled', function (): void {
    config()->set('cache.serializable_classes', false);
    config()->set('cache.default', 'file');
    Cache::forget(SiteSetting::CACHE_KEY);

    $first = SiteSetting::current();
    expect($first)->toBeInstanceOf(SiteSetting::class)
        ->and(Cache::get(SiteSetting::CACHE_KEY))->toBeArray();

    // Second call reads from serialized file cache and must hydrate a real SiteSetting model
    $second = SiteSetting::current();
    expect($second)->toBeInstanceOf(SiteSetting::class)
        ->and($second->id)->toBe($first->id)
        ->and($second->exists)->toBeTrue()
        ->and($second->bank_name)->toBe($first->bank_name);

    // Updating the hydrated instance persists cleanly and clears cache
    $second->update(['store_name' => 'Karima Serialized Check']);
    expect(SiteSetting::current()->store_name)->toBe('Karima Serialized Check');
});
