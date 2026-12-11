<?php

use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Asset;
use App\Models\Collection;
use App\Models\HeroBanner;
use App\Models\PopupBanner;
use App\Models\Product;
use App\Models\PromoBanner;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Media\AssetLibraryService;
use App\Services\RbacService;
use Database\Seeders\RbacSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('media library stores uploads with extracted metadata and a public url', function (): void {
    Storage::fake('public');

    $file = UploadedFile::fake()->image('hero-ramadhan.jpg', 1600, 900);

    $asset = app(AssetLibraryService::class)->storeUpload(
        file: $file,
        disk: 'public',
        name: 'Hero Ramadhan',
        altText: ['id' => 'Hero Ramadhan', 'en' => 'Ramadhan Hero'],
    );

    expect($asset->exists)->toBeTrue()
        ->and($asset->disk)->toBe('public')
        ->and($asset->name)->toBe('Hero Ramadhan')
        ->and($asset->mime_type)->toBeString()->toStartWith('image/')
        ->and($asset->width)->toBe(1600)
        ->and($asset->height)->toBe(900)
        ->and($asset->file_size)->toBeGreaterThan(0)
        ->and($asset->isImage())->toBeTrue()
        ->and($asset->getTranslation('alt_text', 'id'))->toBe('Hero Ramadhan');

    Storage::disk('public')->assertExists($asset->source_path);

    expect($asset->preview_path)->not->toBeNull()
        ->and($asset->url(preferPreview: false))->toContain($asset->source_path)
        ->and($asset->url())->toContain((string) $asset->preview_path);
    Storage::disk('public')->assertExists((string) $asset->preview_path);
});

test('media library replaces files and cleans up the previous upload', function (): void {
    Storage::fake('public');

    $service = app(AssetLibraryService::class);
    $asset = $service->storeUpload(UploadedFile::fake()->image('old.jpg', 400, 300), 'public');
    $oldPath = $asset->source_path;

    $service->replaceUpload($asset, UploadedFile::fake()->image('new.jpg', 800, 600));

    Storage::disk('public')->assertMissing($oldPath);
    Storage::disk('public')->assertExists($asset->refresh()->source_path);

    expect($asset->width)->toBe(800)
        ->and($asset->height)->toBe(600);
});

test('media library blocks deletion while an asset is still referenced', function (): void {
    Storage::fake('public');

    $service = app(AssetLibraryService::class);
    $asset = $service->storeUpload(UploadedFile::fake()->image('collection.jpg'), 'public');
    $path = $asset->source_path;

    $collection = Collection::query()->create([
        'slug' => 'koleksi-ramadhan',
        'name' => ['id' => 'Koleksi Ramadhan', 'en' => 'Ramadhan Collection'],
        'featured_asset_id' => $asset->id,
    ]);

    expect($service->isInUse($asset))->toBeTrue()
        ->and($service->usage($asset))->toHaveKey('koleksi');

    expect(fn () => $asset->delete())->toThrow(DomainException::class);
    Storage::disk('public')->assertExists($path);

    $collection->delete();
    $asset->delete();

    Storage::disk('public')->assertMissing($path);
});

test('collection image prefers a media library asset over a legacy image path', function (): void {
    $asset = Asset::factory()->create(['source_path' => 'assets/library.jpg']);

    $collection = Collection::query()->create([
        'slug' => 'legacy-and-asset',
        'name' => ['id' => 'Legacy', 'en' => 'Legacy'],
        'image_path' => 'collections/legacy.jpg',
        'featured_asset_id' => $asset->id,
    ]);

    expect($collection->imageUrl())->toBe($asset->url());
});

test('media library resource is guarded by rbac permissions', function (): void {
    $this->seed(RbacSeeder::class);

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $contentEditor = User::factory()->create(['role' => UserRole::Customer]);

    app(RbacService::class)->syncUserRoles($contentEditor, [SystemRole::ContentMarketing->value]);

    $this->actingAs($customer)->get('/admin/assets')->assertRedirect('/admin/login');

    $this->actingAs($admin)->get('/admin/assets')->assertOk();
    $this->actingAs($admin)->get('/admin/assets/create')->assertOk();
    $this->actingAs($admin)->get('/admin/collections/create')->assertOk();
    $this->actingAs($admin)->get('/admin/products/create')->assertOk();

    $this->actingAs($contentEditor)->get('/admin/assets')->assertOk();
    $this->actingAs($contentEditor)->get('/admin/assets/create')->assertOk();
});

test('deleting a product keeps its media library asset intact', function (): void {
    Storage::fake('public');

    $service = app(AssetLibraryService::class);
    $asset = $service->storeUpload(UploadedFile::fake()->image('product.jpg'), 'public');

    $product = Product::query()->create([
        'slug' => 'produk-dengan-aset',
        'name' => ['id' => 'Produk', 'en' => 'Product'],
        'featured_asset_id' => $asset->id,
    ]);

    $product->delete();

    expect($asset->fresh())->not->toBeNull();
    Storage::disk('public')->assertExists($asset->source_path);
});

test('storefront models serve full-resolution source urls instead of 400px preview thumbnails', function (): void {
    Storage::fake('public');

    $service = app(AssetLibraryService::class);
    $asset = $service->storeUpload(UploadedFile::fake()->image('full-res.jpg', 1800, 2400), 'public');

    expect($asset->preview_path)->not->toBeNull()
        ->and($asset->sourceUrl())->not->toBe($asset->url());

    $product = Product::query()->create([
        'slug' => 'produk-full-res',
        'name' => ['id' => 'Produk Full Res', 'en' => 'Full Res Product'],
        'featured_asset_id' => $asset->id,
        'image_asset_id' => $asset->id,
    ]);
    $product->assets()->attach($asset->id);

    $collection = Collection::query()->create([
        'slug' => 'koleksi-full-res',
        'name' => ['id' => 'Koleksi Full Res', 'en' => 'Full Res Collection'],
        'featured_asset_id' => $asset->id,
    ]);

    $hero = HeroBanner::query()->create([
        'image_asset_id' => $asset->id,
        'mobile_image_asset_id' => $asset->id,
        'is_active' => true,
    ]);

    $promo = PromoBanner::query()->create([
        'image_asset_id' => $asset->id,
        'is_active' => true,
    ]);

    $popup = PopupBanner::query()->create([
        'title' => 'Popup',
        'image_asset_id' => $asset->id,
        'is_active' => true,
    ]);

    $article = Article::query()->create([
        'slug' => 'artikel-full-res',
        'title' => 'Artikel Full Res',
        'featured_image_asset_id' => $asset->id,
    ]);

    $settings = SiteSetting::current();
    $settings->update([
        'logo_asset_id' => $asset->id,
        'logo_white_asset_id' => $asset->id,
        'footer_logo_asset_id' => $asset->id,
        'favicon_asset_id' => $asset->id,
        'image_asset_id' => $asset->id,
    ]);

    $source = $asset->sourceUrl();

    expect($product->fresh()->primaryImageUrl())->toBe($source)
        ->and($product->fresh()->galleryUrls())->toBe([$source])
        ->and($collection->fresh()->imageUrl())->toBe($source)
        ->and($hero->fresh()->desktopImageUrl())->toBe($source)
        ->and($hero->fresh()->mobileImageUrl())->toBe($source)
        ->and($promo->fresh()->resolvedImageUrl())->toBe($source)
        ->and($popup->fresh()->resolvedImageUrl())->toBe($source)
        ->and($article->fresh()->featuredImageUrl())->toBe($source)
        ->and($settings->fresh()->logoUrl())->toBe($source)
        ->and($settings->fresh()->logoWhiteUrl())->toBe($source)
        ->and($settings->fresh()->footerLogoUrl())->toBe($source)
        ->and($settings->fresh()->customFaviconUrl())->toBe($source)
        ->and($settings->fresh()->seoOgImageUrl())->toBe($source);
});
