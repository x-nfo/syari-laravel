<?php

use App\Enums\UserRole;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Asset;
use App\Models\ColorSwatch;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductVariantSyncService;
use Livewire\Livewire;

test('admin can pick a media library asset for a product variant and spread it across sizes', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();
    $mocha = ColorSwatch::query()->where('code', 'mocha')->firstOrFail();

    $asset = Asset::factory()->create([
        'name' => 'Gamis Hitam Studio',
        'disk' => 'public',
        'source_path' => 'assets/gamis-hitam-studio.jpg',
        'mime_type' => 'image/jpeg',
    ]);

    $product = Product::query()->create([
        'slug' => 'gamis-media-library',
        'name' => ['en' => 'Gamis Media Library', 'id' => 'Gamis Media Library'],
        'is_enabled' => true,
    ]);

    $options = [
        ['name' => 'Color', 'display_type' => 'color_swatch', 'color_swatch_ids' => [$black->id, $mocha->id]],
        ['name' => 'Size', 'display_type' => 'pill', 'values' => ['S', 'M']],
    ];

    $sync = app(ProductVariantSyncService::class);
    $rows = $sync->buildMatrixRows('gamis-media-library', $options, [], 300000, 5);
    $sync->syncToDatabase($product, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => $rows,
    ]);

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    $component = Livewire::test(EditProduct::class, ['record' => $product->id]);
    $keys = array_keys($component->get('data.variant_rows'));
    $firstKey = $keys[0];

    $component
        ->set("data.variant_rows.{$firstKey}.image_asset_id", $asset->id)
        ->callFormComponentAction('variant_rows', 'applyImageToColor', arguments: ['item' => $firstKey])
        ->call('save')
        ->assertHasNoFormErrors();

    $variants = $product->variants()->with('imageAsset')->orderBy('id')->get();
    $blackVariants = $variants->filter(fn ($v) => str_contains($v->sku, 'BLACK'));
    $mochaVariants = $variants->filter(fn ($v) => str_contains($v->sku, 'MOCHA'));

    expect($blackVariants)->toHaveCount(2)
        ->and($blackVariants->every(fn ($v): bool => $v->image_asset_id === $asset->id && $v->image_path === null))->toBeTrue()
        ->and($blackVariants->first()?->ownImageUrl())->toBe($asset->sourceUrl())
        ->and($mochaVariants->every(fn ($v): bool => $v->image_asset_id === null))->toBeTrue();
});

test('variant sync preserves image_asset_id across matrix rebuilds, hydration, and re-sync', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();

    $asset = Asset::factory()->create([
        'name' => 'Khimar Hitam',
        'disk' => 'public',
        'source_path' => 'assets/khimar-hitam.jpg',
        'mime_type' => 'image/jpeg',
    ]);

    $product = Product::query()->create([
        'slug' => 'khimar-sync-asset',
        'name' => ['en' => 'Khimar Sync Asset', 'id' => 'Khimar Sync Asset'],
        'is_enabled' => true,
    ]);

    $options = [
        ['name' => 'Color', 'display_type' => 'color_swatch', 'color_swatch_ids' => [$black->id]],
        ['name' => 'Size', 'display_type' => 'pill', 'values' => ['S', 'M']],
    ];

    $sync = app(ProductVariantSyncService::class);
    $rows = $sync->buildMatrixRows('khimar-sync-asset', $options, [], 250000, 10);
    $rows[0]['image_asset_id'] = $asset->id;

    $rebuilt = $sync->buildMatrixRows('khimar-sync-asset', $options, $rows, 250000, 10);
    expect($rebuilt[0]['image_asset_id'])->toBe($asset->id);

    $sync->syncToDatabase($product, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => $rebuilt,
    ]);

    $hydrated = $sync->hydrateFormState($product->fresh());
    expect($hydrated['variant_rows'][0]['image_asset_id'])->toBe($asset->id)
        ->and($hydrated['variant_rows'][0]['image_asset_id_use_upload'])->toBeFalse();

    $sync->syncToDatabase($product->fresh(), $hydrated);

    expect($product->variants()->pluck('image_asset_id')->unique()->all())->toBe([$asset->id]);
});

test('legacy variants with only image_path and asset variants both render valid urls on storefront', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();
    $mocha = ColorSwatch::query()->where('code', 'mocha')->firstOrFail();

    $asset = Asset::factory()->create([
        'name' => 'Abaya Hitam Media',
        'disk' => 'public',
        'source_path' => 'assets/abaya-hitam-media.jpg',
        'mime_type' => 'image/jpeg',
    ]);

    $product = Product::query()->create([
        'slug' => 'abaya-mixed-media',
        'name' => ['en' => 'Abaya Mixed Media', 'id' => 'Abaya Mixed Media'],
        'is_enabled' => true,
    ]);

    $options = [
        ['name' => 'Color', 'display_type' => 'color_swatch', 'color_swatch_ids' => [$black->id, $mocha->id]],
        ['name' => 'Size', 'display_type' => 'pill', 'values' => ['M']],
    ];

    $sync = app(ProductVariantSyncService::class);
    $rows = $sync->buildMatrixRows('abaya-mixed-media', $options, [], 350000, 5);
    $rows[0]['image_asset_id'] = $asset->id;
    $rows[1]['image_path'] = 'products/variants/abaya-mocha-legacy.jpg';

    $sync->syncToDatabase($product, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => $rows,
    ]);

    $this->get('/en/products/abaya-mixed-media')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.variants.0.image_url', fn (string $url): bool => str_contains($url, 'assets/abaya-hitam-media.jpg'))
            ->where('product.variants.1.image_url', fn (string $url): bool => str_contains($url, 'products/variants/abaya-mocha-legacy.jpg'))
        );
});
