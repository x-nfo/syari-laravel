<?php

use App\Enums\UserRole;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\ColorSwatch;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductVariantSyncService;
use Livewire\Livewire;

test('admin can fill color photos from the form action', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();
    $mocha = ColorSwatch::query()->where('code', 'mocha')->firstOrFail();

    $product = Product::query()->create([
        'slug' => 'gamis-admin-foto',
        'name' => ['en' => 'Gamis Admin Photo', 'id' => 'Gamis Admin Photo'],
    ]);

    $options = [
        ['name' => 'Warna', 'display_type' => 'color_swatch', 'color_swatch_ids' => [$black->id, $mocha->id]],
        ['name' => 'Ukuran', 'display_type' => 'pill', 'values' => ['S', 'M', 'L']],
    ];

    $sync = app(ProductVariantSyncService::class);
    $rows = $sync->buildMatrixRows('gamis-admin-foto', $options, [], 300000, 5);
    $rows[0]['image_path'] = 'products/variants/hitam.jpg';

    $sync->syncToDatabase($product, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => $rows,
    ]);

    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($admin);

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->callFormComponentAction('variant_rows', 'applyImageToColor', arguments: ['item' => 0])
        ->assertHasNoFormErrors()
        ->assertSchemaStateSet(function (array $state): bool {
            $rows = array_values($state['variant_rows']);
            $hitam = 'products/variants/hitam.jpg';

            return is_array($rows[0]['image_path'])
                && reset($rows[0]['image_path']) === $hitam
                && is_array($rows[1]['image_path'])
                && reset($rows[1]['image_path']) === $hitam
                && is_array($rows[2]['image_path'])
                && reset($rows[2]['image_path']) === $hitam
                && blank($rows[3]['image_path']);
        }, 'form');
});
