<?php

use App\Enums\UserRole;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\ColorSwatch;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductVariantSyncService;
use App\Support\MediaHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('a freshly uploaded color photo is spread to other sizes on save', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();
    $mocha = ColorSwatch::query()->where('code', 'mocha')->firstOrFail();

    Storage::fake(MediaHelper::catalogDisk());

    $product = Product::query()->create([
        'slug' => 'gamis-upload-foto',
        'name' => ['en' => 'Gamis Upload Photo', 'id' => 'Gamis Upload Photo'],
    ]);

    $options = [
        ['name' => 'Color', 'display_type' => 'color_swatch', 'color_swatch_ids' => [$black->id, $mocha->id]],
        ['name' => 'Size', 'display_type' => 'pill', 'values' => ['S', 'M', 'L']],
    ];

    $sync = app(ProductVariantSyncService::class);
    $rows = $sync->buildMatrixRows('gamis-upload-foto', $options, [], 300000, 5);
    $sync->syncToDatabase($product, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => $rows,
    ]);

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    $component = Livewire::test(EditProduct::class, ['record' => $product->id]);
    $firstKey = array_key_first($component->get('data.variant_rows'));

    $component
        ->set("data.variant_rows.{$firstKey}.image_path", [UploadedFile::fake()->image('hitam.jpg')])
        ->call('save')
        ->assertHasNoFormErrors();

    $paths = $product->variants()->get()->pluck('image_path')->filter();

    expect($paths)->toHaveCount(3)
        ->and($paths->unique())->toHaveCount(1);
});

test('saving the edit form spreads a stored color photo to the other sizes', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();
    $mocha = ColorSwatch::query()->where('code', 'mocha')->firstOrFail();

    $product = Product::query()->create([
        'slug' => 'gamis-save-foto',
        'name' => ['en' => 'Gamis Save Photo', 'id' => 'Gamis Save Photo'],
    ]);

    $options = [
        ['name' => 'Color', 'display_type' => 'color_swatch', 'color_swatch_ids' => [$black->id, $mocha->id]],
        ['name' => 'Size', 'display_type' => 'pill', 'values' => ['S', 'M', 'L']],
    ];

    $sync = app(ProductVariantSyncService::class);
    $rows = $sync->buildMatrixRows('gamis-save-foto', $options, [], 300000, 5);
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
        ->set("data.variant_rows.{$firstKey}.image_path", ['products/variants/hitam.jpg'])
        ->call('save')
        ->assertHasNoFormErrors();

    $images = $product->variants()->get()->pluck('image_path', 'sku');

    expect($images->filter(fn ($path) => $path === 'products/variants/hitam.jpg'))->toHaveCount(3)
        ->and($images->filter(fn ($path) => $path === null))->toHaveCount(3);
});

test('applying the item action before saving still spreads the photo on save', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();

    Storage::fake(MediaHelper::catalogDisk());

    $product = Product::query()->create([
        'slug' => 'gamis-upload-aksi',
        'name' => ['en' => 'Gamis Upload Action', 'id' => 'Gamis Upload Action'],
    ]);

    $options = [
        ['name' => 'Color', 'display_type' => 'color_swatch', 'color_swatch_ids' => [$black->id]],
        ['name' => 'Size', 'display_type' => 'pill', 'values' => ['S', 'M', 'L']],
    ];

    $sync = app(ProductVariantSyncService::class);
    $rows = $sync->buildMatrixRows('gamis-upload-aksi', $options, [], 300000, 5);
    $sync->syncToDatabase($product, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => $rows,
    ]);

    $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

    $component = Livewire::test(EditProduct::class, ['record' => $product->id]);
    $firstKey = array_key_first($component->get('data.variant_rows'));

    $component
        ->set("data.variant_rows.{$firstKey}.image_path", [UploadedFile::fake()->image('hitam.jpg')])
        ->callFormComponentAction('variant_rows', 'applyImageToColor', arguments: ['item' => $firstKey])
        ->call('save')
        ->assertHasNoFormErrors();

    $paths = $product->variants()->get()->pluck('image_path')->filter();

    expect($paths)->toHaveCount(3)
        ->and($paths->unique())->toHaveCount(1);
});
