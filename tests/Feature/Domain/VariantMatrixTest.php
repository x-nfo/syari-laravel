<?php

use App\Enums\UserRole;
use App\Models\ColorSwatch;
use App\Models\OptionGroup;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ProductVariantSyncService;
use App\Services\VariantMatrixService;

test('variant matrix service generates 3D fashion combinations (color x size x gender) idempotently', function (): void {
    $product = Product::query()->create([
        'slug' => 'sarimbit-karima',
        'name' => ['id' => 'Sarimbit Karima', 'en' => 'Karima Family Set'],
        'weight' => 450,
    ]);

    $warna = OptionGroup::query()->create(['product_id' => $product->id, 'code' => 'warna', 'name' => ['id' => 'Warna', 'en' => 'Color']]);
    $ukuran = OptionGroup::query()->create(['product_id' => $product->id, 'code' => 'ukuran', 'name' => ['id' => 'Ukuran', 'en' => 'Size']]);
    $gender = OptionGroup::query()->create(['product_id' => $product->id, 'code' => 'gender', 'name' => ['id' => 'Model', 'en' => 'Gender']]);

    OptionValue::query()->create(['option_group_id' => $warna->id, 'code' => 'hitam', 'name' => ['id' => 'Hitam', 'en' => 'Black']]);
    OptionValue::query()->create(['option_group_id' => $warna->id, 'code' => 'mocca', 'name' => ['id' => 'Mocca', 'en' => 'Mocha']]);

    OptionValue::query()->create(['option_group_id' => $ukuran->id, 'code' => 's', 'name' => ['id' => 'S', 'en' => 'S']]);
    OptionValue::query()->create(['option_group_id' => $ukuran->id, 'code' => 'm', 'name' => ['id' => 'M', 'en' => 'M']]);
    OptionValue::query()->create(['option_group_id' => $ukuran->id, 'code' => 'l', 'name' => ['id' => 'L', 'en' => 'L']]);

    OptionValue::query()->create(['option_group_id' => $gender->id, 'code' => 'pria', 'name' => ['id' => 'Pria', 'en' => 'Men']]);
    OptionValue::query()->create(['option_group_id' => $gender->id, 'code' => 'wanita', 'name' => ['id' => 'Wanita', 'en' => 'Women']]);

    $service = app(VariantMatrixService::class);

    // 2 Warna x 3 Ukuran x 2 Gender = 12 combinations
    $created = $service->generateMissingVariants($product, defaultPrice: 380000, defaultStock: 15);
    expect($created)->toBe(12)
        ->and($product->variants()->count())->toBe(12);

    // Modify one variant's price, then re-run -> 0 duplicates, custom price preserved
    $first = $product->variants()->with('optionValues')->firstOrFail();
    $first->update(['price' => 425000]);
    expect($first->optionValues)->toHaveCount(3);

    $secondRun = $service->generateMissingVariants($product, defaultPrice: 380000, defaultStock: 15);
    expect($secondRun)->toBe(0)
        ->and($first->refresh()->price)->toBe(425000);

    // Storefront renders product with option_groups & option_value_ids
    $this->get('/en/products/sarimbit-karima')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('storefront/product')
            ->has('product.option_groups', 3)
            ->has('product.variants', 12)
            ->has('product.variants.0.option_value_ids', 3));

    // Admin Create & Edit pages render cleanly with hydrated English-first matrix rows
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin)->get('/admin/products/create')->assertOk();
    $this->actingAs($admin)
        ->get("/admin/products/{$product->id}/edit")
        ->assertOk()
        ->assertSee('Black / S / Men')
        ->assertSee('Mocha / L / Women');
});

test('shopify-style product variant sync handles simple product and live 3D matrix create/edit roundtrip', function (): void {
    $sync = app(ProductVariantSyncService::class);

    // 1. Simple product (single SKU, no variants)
    $simpleProduct = Product::query()->create([
        'slug' => 'khimar-allsize',
        'name' => ['en' => 'All-Size Khimar', 'id' => 'All-Size Khimar'],
    ]);

    $sync->syncToDatabase($simpleProduct, [
        'has_variants' => false,
        'simple_price' => 175000,
        'simple_stock' => 25,
        'simple_sku' => 'KHM-ALL',
    ]);

    expect($simpleProduct->variants()->count())->toBe(1)
        ->and($simpleProduct->variants()->first()?->price)->toBe(175000)
        ->and($simpleProduct->variants()->first()?->stock_on_hand)->toBe(25);

    // 2. Multi-dimensional product (2 Colors x 2 Sizes x 2 Genders = 8 variants)
    $fashionProduct = Product::query()->create([
        'slug' => 'medina-set',
        'name' => ['en' => 'Medina Family Set', 'id' => 'Medina Family Set'],
    ]);

    $options = [
        ['name' => 'Color', 'values' => ['Black', 'Mocha']],
        ['name' => 'Size', 'values' => ['M', 'XL']],
        ['name' => 'Gender', 'values' => ['Men', 'Women']],
    ];

    $rows = $sync->buildMatrixRows('medina-set', $options, [], defaultPrice: 350000, defaultStock: 10);
    expect($rows)->toHaveCount(8)
        ->and($rows[0]['label'])->toBe('Black / M / Men');

    // Customize XL price and regenerate -> custom XL price must be preserved!
    $rows[2]['price'] = 375000;
    $regenerated = $sync->buildMatrixRows('medina-set', $options, $rows, defaultPrice: 350000, defaultStock: 10);
    expect($regenerated[2]['price'])->toBe(375000);

    // Sync to DB and verify OptionGroups, OptionValues, Variants, and pivot
    $sync->syncToDatabase($fashionProduct, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => $regenerated,
    ]);

    expect($fashionProduct->optionGroups()->count())->toBe(3)
        ->and($fashionProduct->variants()->count())->toBe(8)
        ->and($fashionProduct->variants()->with('optionValues')->first()?->optionValues)->toHaveCount(3);

    // Hydrate back into Edit form state
    $hydrated = $sync->hydrateFormState($fashionProduct);
    expect($hydrated['has_variants'])->toBeTrue()
        ->and($hydrated['variant_options'])->toHaveCount(3)
        ->and($hydrated['variant_rows'])->toHaveCount(8);
});

test('color swatch and variant image display modes work end-to-end from admin palette to storefront', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();
    $mocha = ColorSwatch::query()->where('code', 'mocha')->firstOrFail();

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin)->get('/admin/color-swatches')->assertOk();

    $sync = app(ProductVariantSyncService::class);

    // Mode 1: color_swatch
    $swatchProduct = Product::query()->create([
        'slug' => 'abaya-swatch-mode',
        'name' => ['en' => 'Abaya Swatch Mode', 'id' => 'Abaya Swatch Mode'],
    ]);

    $swatchOptions = [
        ['name' => 'Color', 'display_type' => 'color_swatch', 'color_swatch_ids' => [$black->id, $mocha->id]],
        ['name' => 'Size', 'display_type' => 'pill', 'values' => ['M', 'L']],
    ];
    $swatchRows = $sync->buildMatrixRows('abaya-swatch-mode', $swatchOptions, [], 350000, 10);
    $sync->syncToDatabase($swatchProduct, [
        'has_variants' => true,
        'variant_options' => $swatchOptions,
        'variant_rows' => $swatchRows,
    ]);

    $this->get('/en/products/abaya-swatch-mode')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.option_groups.0.display_type', 'color_swatch')
            ->where('product.option_groups.0.values.0.color_hex', $black->hex)
            ->where('product.option_groups.1.display_type', 'pill'));

    // Mode 2: variant_image
    $photoProduct = Product::query()->create([
        'slug' => 'abaya-photo-mode',
        'name' => ['en' => 'Abaya Photo Mode', 'id' => 'Abaya Photo Mode'],
    ]);

    $photoOptions = [
        ['name' => 'Color', 'display_type' => 'variant_image', 'color_swatch_ids' => [$black->id, $mocha->id]],
    ];
    $photoRows = $sync->buildMatrixRows('abaya-photo-mode', $photoOptions, [], 390000, 5);
    $photoRows[0]['image_path'] = 'products/variants/black-abaya.jpg';
    $sync->syncToDatabase($photoProduct, [
        'has_variants' => true,
        'variant_options' => $photoOptions,
        'variant_rows' => $photoRows,
    ]);

    $this->get('/en/products/abaya-photo-mode')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.option_groups.0.display_type', 'variant_image')
            ->where('product.option_groups.0.values.0.variant_image_url', fn (string $url): bool => str_contains($url, 'black-abaya.jpg')));
});

test('multi-color swatches (2 colors and 3+ colors) sync to variants, render in admin, and expose color_hexes on storefront', function (): void {
    // 1. Seeded 2-color swatches (Mauve & Moss, Wood & Beige)
    $mauveMoss = ColorSwatch::query()->where('code', 'mauve-moss')->firstOrFail();
    $woodBeige = ColorSwatch::query()->where('code', 'wood-beige')->firstOrFail();

    expect($mauveMoss->resolvedColors())->toBe(['#B784A7', '#6B7B5C'])
        ->and($mauveMoss->hex)->toBe('#B784A7')
        ->and($mauveMoss->cssBackground())->toContain('linear-gradient(135deg, #B784A7 0%, #B784A7 50%, #6B7B5C 50%, #6B7B5C 100%)')
        ->and($woodBeige->resolvedColors())->toBe(['#7C5A43', '#E0CBB5']);

    // 2. Custom 3-color swatch
    $triColor = ColorSwatch::query()->create([
        'name' => 'Wood, Beige & Cream',
        'code' => 'wood-beige-cream',
        'colors' => ['#7c5a43', '#e0cbb5', '#efe5d5'],
    ]);

    expect($triColor->hex)->toBe('#7C5A43')
        ->and($triColor->resolvedColors())->toBe(['#7C5A43', '#E0CBB5', '#EFE5D5'])
        ->and($triColor->cssBackground())->toStartWith('conic-gradient(');

    // 3. Admin ColorSwatches index/create/edit pages render cleanly with multi-color previews
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin)->get('/admin/color-swatches')->assertOk()->assertSee('Mauve & Moss')->assertSee('2 colors');
    $this->actingAs($admin)->get('/admin/color-swatches/create')->assertOk();
    $this->actingAs($admin)->get("/admin/color-swatches/{$mauveMoss->id}/edit")->assertOk()->assertSee('2-tone split swatch');

    // 4. Sync product with 2-color & 3-color swatches + sizes
    $product = Product::query()->create([
        'slug' => 'gamis-duotone',
        'name' => ['en' => 'Duotone Syari Gamis', 'id' => 'Gamis Syari Duotone'],
    ]);

    $sync = app(ProductVariantSyncService::class);
    $options = [
        [
            'name' => 'Color',
            'display_type' => 'color_swatch',
            'color_swatch_ids' => [$mauveMoss->id, $woodBeige->id, $triColor->id],
        ],
        [
            'name' => 'Size',
            'display_type' => 'pill',
            'values' => ['M', 'L'],
        ],
    ];

    $rows = $sync->buildMatrixRows('gamis-duotone', $options, [], 420000, 8);
    expect($rows)->toHaveCount(6)
        ->and($rows[0]['label'])->toBe('Mauve & Moss / M')
        ->and($rows[0]['sku'])->toBe('GAMIS-DUOTONE-MAUVE-MOSS-M');

    $sync->syncToDatabase($product, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => $rows,
    ]);

    // Storefront exposes full color_hexes arrays for 2-color and 3-color options
    $this->get('/en/products/gamis-duotone')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.option_groups.0.display_type', 'color_swatch')
            ->where('product.option_groups.0.values.0.name', 'Mauve & Moss')
            ->where('product.option_groups.0.values.0.color_hexes', ['#B784A7', '#6B7B5C'])
            ->where('product.option_groups.0.values.1.name', 'Wood & Beige')
            ->where('product.option_groups.0.values.1.color_hexes', ['#7C5A43', '#E0CBB5'])
            ->where('product.option_groups.0.values.2.color_hexes', ['#7C5A43', '#E0CBB5', '#EFE5D5']));

    // Hydrate roundtrip preserves multi-color swatch IDs cleanly
    $hydrated = $sync->hydrateFormState($product);
    expect($hydrated['variant_options'][0]['color_swatch_ids'])
        ->toBe([$mauveMoss->id, $woodBeige->id, $triColor->id])
        ->and($hydrated['bulk_price'])->toBeNull()
        ->and($hydrated['bulk_compare_at_price'])->toBeNull()
        ->and($hydrated['bulk_stock'])->toBeNull();
});

test('bulk apply only updates filled fields and preserves existing variant price, compare-at price, and stock', function (): void {
    $sync = app(ProductVariantSyncService::class);

    $product = Product::query()->create([
        'slug' => 'gamis-bulk-partial',
        'name' => ['en' => 'Bulk Partial Gamis', 'id' => 'Gamis Bulk Parsial'],
    ]);

    $options = [
        ['name' => 'Size', 'display_type' => 'pill', 'values' => ['S', 'M']],
    ];

    $initialRows = [
        [
            'combination_key' => 'size:s',
            'label' => 'S',
            'option_pairs' => [['group_code' => 'size', 'group_name' => 'Size', 'value_code' => 's', 'value_name' => 'S']],
            'sku' => 'BULK-S',
            'price' => 250000,
            'compare_at_price' => 300000,
            'stock_on_hand' => 12,
        ],
        [
            'combination_key' => 'size:m',
            'label' => 'M',
            'option_pairs' => [['group_code' => 'size', 'group_name' => 'Size', 'value_code' => 'm', 'value_name' => 'M']],
            'sku' => 'BULK-M',
            'price' => 275000,
            'compare_at_price' => null,
            'stock_on_hand' => 5,
        ],
    ];

    $sync->syncToDatabase($product, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => $initialRows,
    ]);

    $hydrated = $sync->hydrateFormState($product);
    $rows = $hydrated['variant_rows'];

    // 1. Only compare_at_price filled -> price and stock_on_hand stay intact
    $onlyCompare = $sync->applyBulkValues($rows, null, '350000', '');
    expect($onlyCompare['applied_fields'])->toBe(['compare_at_price'])
        ->and($onlyCompare['rows'][0]['price'])->toBe(250000)
        ->and($onlyCompare['rows'][0]['compare_at_price'])->toBe(350000)
        ->and($onlyCompare['rows'][0]['stock_on_hand'])->toBe(12)
        ->and($onlyCompare['rows'][1]['price'])->toBe(275000)
        ->and($onlyCompare['rows'][1]['compare_at_price'])->toBe(350000)
        ->and($onlyCompare['rows'][1]['stock_on_hand'])->toBe(5);

    // 2. Only price filled -> compare_at_price and stock_on_hand stay intact
    $onlyPrice = $sync->applyBulkValues($rows, 260000, null, null);
    expect($onlyPrice['applied_fields'])->toBe(['price'])
        ->and($onlyPrice['rows'][0]['price'])->toBe(260000)
        ->and($onlyPrice['rows'][0]['compare_at_price'])->toBe(300000)
        ->and($onlyPrice['rows'][0]['stock_on_hand'])->toBe(12)
        ->and($onlyPrice['rows'][1]['price'])->toBe(260000)
        ->and($onlyPrice['rows'][1]['compare_at_price'])->toBeNull()
        ->and($onlyPrice['rows'][1]['stock_on_hand'])->toBe(5);

    // 3. Only stock filled -> price and compare_at_price stay intact
    $onlyStock = $sync->applyBulkValues($rows, '', null, 20);
    expect($onlyStock['applied_fields'])->toBe(['stock_on_hand'])
        ->and($onlyStock['rows'][0]['price'])->toBe(250000)
        ->and($onlyStock['rows'][0]['compare_at_price'])->toBe(300000)
        ->and($onlyStock['rows'][0]['stock_on_hand'])->toBe(20)
        ->and($onlyStock['rows'][1]['price'])->toBe(275000)
        ->and($onlyStock['rows'][1]['compare_at_price'])->toBeNull()
        ->and($onlyStock['rows'][1]['stock_on_hand'])->toBe(20);

    // 4. compare_at_price = 0 clears compare_at_price without touching price/stock
    $clearCompare = $sync->applyBulkValues($rows, null, 0, null);
    expect($clearCompare['applied_fields'])->toBe(['compare_at_price'])
        ->and($clearCompare['rows'][0]['price'])->toBe(250000)
        ->and($clearCompare['rows'][0]['compare_at_price'])->toBeNull()
        ->and($clearCompare['rows'][0]['stock_on_hand'])->toBe(12);

    // 5. All blank -> no changes
    $allBlank = $sync->applyBulkValues($rows, null, '', null);
    expect($allBlank['applied_fields'])->toBe([])
        ->and($allBlank['rows'])->toBe($rows);

    // 6. Persisting partial bulk compare_at_price does not overwrite price/stock or create stock movements
    $movementCountBefore = StockMovement::query()->count();
    $sync->syncToDatabase($product, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => $onlyCompare['rows'],
    ]);

    $variants = $product->variants()->orderBy('sku')->get()->keyBy('sku');
    expect($variants['BULK-S']->price)->toBe(250000)
        ->and($variants['BULK-S']->compare_at_price)->toBe(350000)
        ->and($variants['BULK-S']->stock_on_hand)->toBe(12)
        ->and($variants['BULK-M']->price)->toBe(275000)
        ->and($variants['BULK-M']->compare_at_price)->toBe(350000)
        ->and($variants['BULK-M']->stock_on_hand)->toBe(5)
        ->and(StockMovement::query()->count())->toBe($movementCountBefore);
});
