<?php

use App\Models\ColorSwatch;
use App\Models\Product;
use App\Services\ProductVariantSyncService;

test('one color photo is reused across all sizes of the same color on save', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();
    $mocha = ColorSwatch::query()->where('code', 'mocha')->firstOrFail();

    $product = Product::query()->create([
        'slug' => 'gamis-foto-warna',
        'name' => ['en' => 'Gamis Photo per Color', 'id' => 'Gamis Foto per Warna'],
    ]);

    $options = [
        ['name' => 'Warna', 'display_type' => 'color_swatch', 'color_swatch_ids' => [$black->id, $mocha->id]],
        ['name' => 'Ukuran', 'display_type' => 'pill', 'values' => ['S', 'M', 'L']],
    ];

    $sync = app(ProductVariantSyncService::class);
    $rows = $sync->buildMatrixRows('gamis-foto-warna', $options, [], 300000, 5);

    // Only one size per color gets a photo, as the admin would do.
    $rows[0]['image_path'] = 'products/variants/hitam.jpg';
    $rows[3]['image_path'] = 'products/variants/mocca.jpg';

    $sync->syncToDatabase($product, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => $rows,
    ]);

    $variants = $product->variants()->get();

    expect($variants->where('image_path', 'products/variants/hitam.jpg'))->toHaveCount(3)
        ->and($variants->where('image_path', 'products/variants/mocca.jpg'))->toHaveCount(3)
        ->and($variants->whereNull('image_path'))->toHaveCount(0);
});

test('photo propagation only fills empty rows and can be scoped to one color', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();
    $mocha = ColorSwatch::query()->where('code', 'mocha')->firstOrFail();

    $sync = app(ProductVariantSyncService::class);
    $options = [
        ['name' => 'Warna', 'display_type' => 'color_swatch', 'color_swatch_ids' => [$black->id, $mocha->id]],
        ['name' => 'Ukuran', 'display_type' => 'pill', 'values' => ['S', 'M', 'L']],
    ];

    $rows = $sync->buildMatrixRows('khimar-foto-warna', $options, [], 250000, 5);
    $rows[0]['image_path'] = 'products/variants/hitam.jpg';
    $rows[1]['image_path'] = 'products/variants/hitam-custom.jpg';
    $rows[3]['image_path'] = 'products/variants/mocca.jpg';

    // Scope to the first color only: Mocha rows stay untouched.
    $scoped = $sync->propagateImagesByColor($rows, $options, 0);

    expect($scoped['updated'])->toBe(1)
        ->and($scoped['rows'][2]['image_path'])->toBe('products/variants/hitam.jpg')
        ->and($scoped['rows'][1]['image_path'])->toBe('products/variants/hitam-custom.jpg')
        ->and($scoped['rows'][4]['image_path'])->toBeNull();

    // Full propagation fills the remaining Mocha sizes but keeps the custom photo.
    $all = $sync->propagateImagesByColor($rows, $options);

    expect($all['updated'])->toBe(3)
        ->and($all['rows'][1]['image_path'])->toBe('products/variants/hitam-custom.jpg')
        ->and($all['rows'][4]['image_path'])->toBe('products/variants/mocca.jpg')
        ->and($all['rows'][5]['image_path'])->toBe('products/variants/mocca.jpg');
});

test('photo propagation skips rows with a fresh un-stored upload', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();
    $mocha = ColorSwatch::query()->where('code', 'mocha')->firstOrFail();

    $sync = app(ProductVariantSyncService::class);
    $options = [
        ['name' => 'Warna', 'display_type' => 'color_swatch', 'color_swatch_ids' => [$black->id, $mocha->id]],
        ['name' => 'Ukuran', 'display_type' => 'pill', 'values' => ['S', 'M']],
    ];

    $rows = $sync->buildMatrixRows('khimar-upload-baru', $options, [], 250000, 5);

    // A not-yet-stored Livewire upload and a stored path on the same color.
    $rows[0]['image_path'] = [new ArrayObject];
    $rows[1]['image_path'] = 'products/variants/hitam.jpg';

    $result = $sync->propagateImagesByColor($rows, $options);

    expect($result['updated'])->toBe(0)
        ->and($result['rows'][0]['image_path'][0])->toBeInstanceOf(ArrayObject::class);
});

test('photo propagation is a no-op for products without a color option', function (): void {
    $sync = app(ProductVariantSyncService::class);
    $options = [
        ['name' => 'Ukuran', 'display_type' => 'pill', 'values' => ['M', 'L']],
    ];

    $rows = $sync->buildMatrixRows('tanpa-warna', $options, [], 100000, 5);
    $rows[0]['image_path'] = 'products/variants/unik.jpg';

    $result = $sync->propagateImagesByColor($rows, $options);

    expect($result['updated'])->toBe(0)
        ->and($result['rows'][1]['image_path'])->toBeNull();
});

test('storefront serves the color photo for sizes that have no photo of their own', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();
    $mocha = ColorSwatch::query()->where('code', 'mocha')->firstOrFail();

    $product = Product::query()->create([
        'slug' => 'gamis-foto-frontend',
        'name' => ['en' => 'Gamis Photo Frontend', 'id' => 'Gamis Foto Frontend'],
    ]);

    $options = [
        ['name' => 'Color', 'display_type' => 'color_swatch', 'color_swatch_ids' => [$black->id, $mocha->id]],
        ['name' => 'Size', 'display_type' => 'pill', 'values' => ['S', 'M']],
    ];

    $sync = app(ProductVariantSyncService::class);
    $rows = $sync->buildMatrixRows('gamis-foto-frontend', $options, [], 300000, 5);
    $rows[0]['image_path'] = 'products/variants/hitam.jpg';
    $rows[2]['image_path'] = 'products/variants/mocca.jpg';

    // Write the rows directly so the DB really only has one photo per color.
    $sync->syncToDatabase($product, [
        'has_variants' => true,
        'variant_options' => [
            ['name' => 'Color', 'display_type' => 'color_swatch', 'color_swatch_ids' => [$black->id, $mocha->id]],
            ['name' => 'Size', 'display_type' => 'pill', 'values' => ['S', 'M']],
        ],
        'variant_rows' => $rows,
    ]);

    $product->variants()->update(['image_path' => null]);
    $product->variants()->where('sku', 'like', '%-BLACK-S')->update(['image_path' => 'products/variants/hitam.jpg']);
    $product->variants()->where('sku', 'like', '%-MOCHA-S')->update(['image_path' => 'products/variants/mocca.jpg']);

    $this->get('/en/products/gamis-foto-frontend')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.option_groups.0.values.0.variant_image_url', fn (string $url): bool => str_contains($url, 'hitam.jpg'))
            ->where('product.option_groups.0.values.1.variant_image_url', fn (string $url): bool => str_contains($url, 'mocca.jpg'))
            ->where('product.variants', fn ($variants): bool => collect($variants)->every(
                fn (array $variant): bool => str_contains((string) $variant['image_url'], 'hitam.jpg')
                    || str_contains((string) $variant['image_url'], 'mocca.jpg'),
            )));
});
