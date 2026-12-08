<?php

use App\Enums\UserRole;
use App\Filament\Pages\SiteSettingsPage;
use App\Models\Asset;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Media\AssetLibraryService;
use App\Services\Media\SvgSanitizer;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

function svgUpload(string $contents, string $name = 'icon.svg'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $contents);
}

test('media library accepts svg uploads and stores them sanitized', function (): void {
    $dirty = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" onload="alert(1)">
    <script>alert(2)</script>
    <foreignObject width="10" height="10"><div xmlns="http://www.w3.org/1999/xhtml">x</div></foreignObject>
    <rect width="64" height="64" fill="#111"/>
</svg>
SVG;

    $asset = app(AssetLibraryService::class)->storeUpload(svgUpload($dirty), 'public', 'branding');

    expect($asset->mime_type)->toBe('image/svg+xml')
        ->and($asset->source_path)->toEndWith('.svg');

    $stored = Storage::disk('public')->get($asset->source_path);

    expect($stored)
        ->not->toContain('script')
        ->not->toContain('onload')
        ->not->toContain('onerror')
        ->not->toContain('foreignObject')
        ->toContain('<rect');

    Storage::disk('public')->delete($asset->source_path);
});

test('an unparseable svg is rejected instead of stored raw', function (): void {
    $notSvg = "this is just text, not markup\n\x00\x01";

    $upload = svgUpload($notSvg);

    // The mime sniffed from content is not svg, so the whitelist rejects it first.
    expect(fn () => app(AssetLibraryService::class)->storeUpload($upload, 'public', 'branding'))
        ->toThrow(RuntimeException::class);
});

test('svg sanitizer strips event handlers, scripts, and remote references', function (): void {
    $dirty = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="40" height="40">
    <a xlink:href="javascript:alert(1)"><rect width="40" height="40"/></a>
    <image href="https://evil.example.com/track.png"/>
    <script>alert(2)</script>
    <animate attributeName="xlink:href" values="javascript:alert(3)"/>
</svg>
SVG;

    $clean = app(SvgSanitizer::class)->sanitize($dirty);

    expect($clean)
        ->not->toContain('javascript:')
        ->not->toContain('<script')
        ->not->toContain('animate')
        ->not->toContain('evil.example.com')
        ->toContain('<rect');
});

test('site settings logo upload sanitizes inline svg uploads too', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    $dirty = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" width="200" height="80" onload="alert(1)">
    <script>alert(2)</script>
    <rect width="200" height="80" fill="#222"/>
</svg>
SVG;

    Livewire::test(SiteSettingsPage::class)
        ->set('data.logo_asset_id_use_upload', true)
        ->set('data.logo_path', svgUpload($dirty, 'logo.svg'))
        ->call('save')
        ->assertHasNoFormErrors();

    $setting = SiteSetting::query()->first();

    expect($setting?->logo_path)->toEndWith('.svg');

    $stored = Storage::disk('public')->get($setting->logo_path);

    expect($stored)
        ->not->toContain('script')
        ->not->toContain('onload')
        ->toContain('<rect');

    Storage::disk('public')->delete($setting->logo_path);
});

test('svg assets appear in the media library picker for logo slots', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    $asset = Asset::factory()->create([
        'name' => 'site-icon.svg',
        'mime_type' => 'image/svg+xml',
        'disk' => 'public',
        'source_path' => 'branding/site-icon.svg',
    ]);

    Livewire::test(SiteSettingsPage::class)
        ->set('data.logo_asset_id', $asset->id)
        ->call('save')
        ->assertHasNoFormErrors();

    expect(SiteSetting::query()->first()?->logo_asset_id)->toBe($asset->id)
        ->and(SiteSetting::query()->first()?->logoUrl())->toContain('site-icon.svg');
});
