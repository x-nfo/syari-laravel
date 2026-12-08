<?php

use App\Enums\UserRole;
use App\Filament\Pages\SiteSettingsPage;
use App\Models\Asset;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Media\AssetLibraryService;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

test('site settings accept a media library asset for each logo slot', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    $asset = Asset::factory()->create([
        'name' => 'logo-library.png',
        'disk' => 'public',
        'source_path' => 'branding/logo-library.png',
        'mime_type' => 'image/png',
    ]);

    Livewire::test(SiteSettingsPage::class)
        ->set('data.logo_asset_id', $asset->id)
        ->set('data.logo_white_asset_id', $asset->id)
        ->set('data.footer_logo_asset_id', $asset->id)
        ->set('data.favicon_asset_id', $asset->id)
        ->call('save')
        ->assertHasNoFormErrors();

    $setting = SiteSetting::query()->first();

    expect($setting?->logo_asset_id)->toBe($asset->id)
        ->and($setting?->logo_white_asset_id)->toBe($asset->id)
        ->and($setting?->footer_logo_asset_id)->toBe($asset->id)
        ->and($setting?->favicon_asset_id)->toBe($asset->id)
        ->and($setting?->logoUrl())->toContain('branding/logo-library.png')
        ->and($setting?->logoWhiteUrl())->toContain('branding/logo-library.png')
        ->and($setting?->footerLogoUrl())->toContain('branding/logo-library.png')
        ->and($setting?->faviconUrl())->toContain('branding/logo-library.png');
});

test('logo upload still works when the upload toggle is on', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    Livewire::test(SiteSettingsPage::class)
        ->set('data.logo_asset_id_use_upload', true)
        ->set('data.logo_path', UploadedFile::fake()->image('uploaded-logo.png', 200, 80))
        ->call('save')
        ->assertHasNoFormErrors();

    $setting = SiteSetting::query()->first();

    expect($setting?->logo_path)->toBeString()
        ->and($setting?->logo_path)->toContain('branding/')
        ->and($setting?->logo_asset_id)->toBeNull()
        ->and($setting?->logoUrl())->toContain('branding/');
});

test('existing uploaded logo re-enables the upload toggle on hydration', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    Storage::disk('public')->put('branding/existing-logo.png', 'png');

    SiteSetting::current()->update(['logo_path' => 'branding/existing-logo.png']);

    Livewire::test(SiteSettingsPage::class)
        ->assertFormSet([
            'logo_asset_id_use_upload' => true,
            'logo_path' => 'branding/existing-logo.png',
        ]);

    Storage::disk('public')->delete('branding/existing-logo.png');
});

test('assets attached to site settings logo slots count as in use', function (): void {
    $asset = Asset::factory()->create();

    SiteSetting::current()->update(['favicon_asset_id' => $asset->id]);

    expect(app(AssetLibraryService::class)->isInUse($asset->fresh()))->toBeTrue();
});

test('settings page renders the media library pickers for every logo slot', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    $this->get('/admin/site-settings')
        ->assertOk()
        ->assertSee('Unggah Logo Baru')
        ->assertSee('Unggah Favicon Baru')
        ->assertSee('Media Library');
});

test('logo url helpers issue no extra queries after the settings cache is warmed', function (): void {
    $asset = Asset::factory()->create([
        'name' => 'logo-query-count.png',
        'disk' => 'public',
        'source_path' => 'branding/logo-query-count.png',
        'mime_type' => 'image/png',
    ]);

    SiteSetting::current()->update([
        'logo_asset_id' => $asset->id,
        'logo_white_asset_id' => $asset->id,
        'footer_logo_asset_id' => $asset->id,
        'favicon_asset_id' => $asset->id,
    ]);

    SiteSetting::clearCache();
    $setting = SiteSetting::current();

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    $setting->logoUrl();
    $setting->logoWhiteUrl();
    $setting->footerLogoUrl();
    $setting->faviconUrl();

    expect($queries)->toBe(0)
        ->and($setting->relationLoaded('logoAsset'))->toBeTrue()
        ->and($setting->relationLoaded('faviconAsset'))->toBeTrue();
});

test('hydrating settings without linked assets runs no asset query', function (): void {
    SiteSetting::clearCache();

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    SiteSetting::current()->logoUrl();

    expect(collect($queries)->filter(fn (string $sql): bool => str_contains($sql, 'from "assets"')))->toBeEmpty();
});

test('shared media asset is still loaded once for repeated slots', function (): void {
    $asset = Asset::factory()->create(['source_path' => 'branding/shared.png']);

    SiteSetting::current()->update([
        'logo_asset_id' => $asset->id,
        'footer_logo_asset_id' => $asset->id,
    ]);

    SiteSetting::clearCache();

    $assetQueries = [];
    DB::listen(function ($query) use (&$assetQueries): void {
        if (str_contains($query->sql, 'from "assets"')) {
            $assetQueries[] = $query->sql;
        }
    });

    $setting = SiteSetting::current();

    expect($assetQueries)->toHaveCount(1)
        ->and($setting->logoAsset?->id)->toBe($asset->id)
        ->and($setting->footerLogoAsset?->id)->toBe($asset->id);
});

test('storefront receives the asset url for a library logo', function (): void {
    $asset = Asset::factory()->create([
        'name' => 'logo-storefront.png',
        'disk' => 'public',
        'source_path' => 'branding/logo-storefront.png',
        'mime_type' => 'image/png',
    ]);

    SiteSetting::current()->update(['logo_asset_id' => $asset->id]);
    SiteSetting::clearCache();

    $this->get('/id')
        ->assertOk()
        ->assertSee('logo-storefront.png', false);
});
