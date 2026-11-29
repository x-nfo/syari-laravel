<?php

use App\Models\Asset;
use App\Models\HeroBanner;

test('hero banner exposes desktop and mobile video urls to the storefront', function (): void {
    HeroBanner::query()->create([
        'headline' => 'Koleksi Ramadhan',
        'image_url' => 'banners/hero/ramadhan-poster.jpg',
        'video_url' => 'banners/hero/ramadhan-desktop.mp4',
        'mobile_video_url' => 'banners/hero/ramadhan-mobile.mp4',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $this->get('/id')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('heroBanners.0.video_url', fn (string $url): bool => str_contains($url, '/storage/banners/hero/ramadhan-desktop.mp4'))
            ->where('heroBanners.0.mobile_video_url', fn (string $url): bool => str_contains($url, '/storage/banners/hero/ramadhan-mobile.mp4')));
});

test('hero banner falls back to a media library video asset', function (): void {
    $asset = Asset::query()->create([
        'name' => 'Hero Video',
        'disk' => 'public',
        'source_path' => 'assets/hero-video.mp4',
        'mime_type' => 'video/mp4',
        'file_size' => 1024,
    ]);

    HeroBanner::query()->create([
        'headline' => 'Koleksi Ramadhan',
        'video_asset_id' => $asset->id,
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $this->get('/id')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('heroBanners.0.video_url', fn (string $url): bool => str_contains($url, '/storage/assets/hero-video.mp4')));
});

test('hero banner can be published as pure media without headline subtitle or cta', function (): void {
    HeroBanner::query()->create([
        'headline' => '',
        'subtitle' => '',
        'cta_text' => '',
        'cta_link' => '',
        'image_url' => 'banners/hero/ramadhan-poster.jpg',
        'video_url' => 'banners/hero/ramadhan-desktop.mp4',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $banner = HeroBanner::query()->firstOrFail();

    expect($banner->headline)->toBe('')
        ->and($banner->subtitle)->toBe('')
        ->and($banner->cta_text)->toBe('')
        ->and($banner->cta_link)->toBe('');

    $this->get('/id')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('heroBanners.0.headline', '')
            ->where('heroBanners.0.subtitle', '')
            ->where('heroBanners.0.cta_text', '')
            ->where('heroBanners.0.cta_link', ''));
});

test('hero banner no longer forces a default cta when fields are omitted', function (): void {
    $banner = HeroBanner::query()->create([
        'image_url' => 'banners/hero/ramadhan-poster.jpg',
        'is_active' => true,
    ]);

    expect($banner->fresh()->cta_text)->toBe('')
        ->and($banner->fresh()->cta_link)->toBe('');
});
