<?php

use App\Models\Asset;
use App\Models\Collection;
use App\Models\Product;
use App\Services\Media\AssetLibraryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('public');
});

test('usage guard counts references from soft-deleted products', function (): void {
    $asset = Asset::factory()->create(['disk' => 'public', 'source_path' => 'assets/x.jpg']);

    $product = Product::query()->create([
        'slug' => 'produk-soft-delete',
        'name' => ['id' => 'Produk', 'en' => 'Product'],
        'featured_asset_id' => $asset->id,
    ]);
    $product->delete();

    $service = app(AssetLibraryService::class);

    expect($service->isInUse($asset))->toBeTrue()
        ->and(fn () => $asset->delete())->toThrow(DomainException::class);
});

test('asset preview thumbnail is generated on upload and cleaned on delete', function (): void {
    $service = app(AssetLibraryService::class);
    $asset = $service->storeUpload(UploadedFile::fake()->image('banner.jpg', 1600, 900), 'public');

    expect($asset->preview_path)->not->toBeNull();
    Storage::disk('public')->assertExists((string) $asset->preview_path);

    $preview = (string) $asset->preview_path;
    $asset->delete();

    Storage::disk('public')->assertMissing($preview);
});

test('orphan cleanup command removes only unused assets past the retention window', function (): void {
    $service = app(AssetLibraryService::class);

    $orphan = $service->storeUpload(UploadedFile::fake()->image('orphan.jpg', 100, 100), 'public');
    $orphan->forceFill(['created_at' => Carbon::now()->subDays(60)])->save();

    $fresh = $service->storeUpload(UploadedFile::fake()->image('fresh.jpg', 100, 100), 'public');

    $used = $service->storeUpload(UploadedFile::fake()->image('used.jpg', 100, 100), 'public');
    $used->forceFill(['created_at' => Carbon::now()->subDays(60)])->save();
    Collection::query()->create([
        'slug' => 'koleksi-pakai-aset',
        'name' => ['id' => 'Koleksi', 'en' => 'Collection'],
        'featured_asset_id' => $used->id,
    ]);

    $this->artisan('karima:cleanup-orphan-assets --days=30')
        ->assertSuccessful();

    expect(Asset::query()->find($orphan->id))->toBeNull()
        ->and(Asset::query()->find($used->id))->not->toBeNull()
        ->and(Asset::query()->find($fresh->id))->not->toBeNull();
});

test('orphan cleanup dry run does not delete anything', function (): void {
    $service = app(AssetLibraryService::class);
    $orphan = $service->storeUpload(UploadedFile::fake()->image('orphan.jpg', 100, 100), 'public');
    $orphan->forceFill(['created_at' => Carbon::now()->subDays(60)])->save();

    $this->artisan('karima:cleanup-orphan-assets --days=30 --dry-run')
        ->assertSuccessful();

    expect(Asset::query()->find($orphan->id))->not->toBeNull();
});
