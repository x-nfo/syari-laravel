<?php

use App\Enums\UserRole;
use App\Filament\Resources\ColorSwatches\Pages\CreateColorSwatch;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Asset;
use App\Models\ColorSwatch;
use App\Models\OptionGroup;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Livewire\Livewire;

test('editing and saving a vendure-migrated product with photos preserves variant names and hex option values', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();
    $choco = ColorSwatch::query()->firstOrCreate(
        ['code' => 'choco'],
        ['name' => 'Choco', 'hex' => '#A68483', 'colors' => ['#A68483']],
    );

    $product = Product::query()->create([
        'vendure_id' => '1',
        'slug' => 'hayya',
        'name' => ['id' => 'Hayya Series', 'en' => 'Hayya Series'],
        'is_enabled' => true,
    ]);

    $colorGroup = OptionGroup::query()->create([
        'vendure_id' => '3',
        'product_id' => $product->id,
        'code' => 'color',
        'name' => ['id' => 'color', 'en' => 'color'],
        'display_type' => 'color_swatch',
    ]);

    $sizeGroup = OptionGroup::query()->create([
        'vendure_id' => '4',
        'product_id' => $product->id,
        'code' => 'size',
        'name' => ['id' => 'size', 'en' => 'size'],
        'display_type' => 'pill',
    ]);

    $ovBlack = OptionValue::query()->create([
        'vendure_id' => '7',
        'option_group_id' => $colorGroup->id,
        'code' => 'black',
        'name' => ['id' => 'Black', 'en' => 'Black'],
        'color_hex' => '#000000',
        'color_hexes' => ['#000000'],
        'color_swatch_id' => $black->id,
    ]);

    $ovChoco = OptionValue::query()->create([
        'vendure_id' => '8',
        'option_group_id' => $colorGroup->id,
        'code' => '#a68483',
        'name' => ['id' => 'Choco', 'en' => 'Choco'],
        'color_hex' => '#A68483',
        'color_hexes' => ['#A68483'],
        'color_swatch_id' => $choco->id,
    ]);

    $ovS = OptionValue::query()->create([
        'vendure_id' => '9',
        'option_group_id' => $sizeGroup->id,
        'code' => 's',
        'name' => ['id' => 'S', 'en' => 'S'],
    ]);

    $blackS = ProductVariant::query()->create([
        'vendure_id' => '9',
        'product_id' => $product->id,
        'sku' => 'HAYYA-BLACK-S',
        'name' => ['id' => 'Hayya Black S', 'en' => 'Hayya Black S'],
        'price' => 749000,
        'stock_on_hand' => 6,
    ]);
    $blackS->optionValues()->sync([$ovBlack->id, $ovS->id]);

    $chocoS = ProductVariant::query()->create([
        'vendure_id' => '13',
        'product_id' => $product->id,
        'sku' => 'HAYYA-CHOCO-S',
        'name' => ['id' => 'Hayya Choco S', 'en' => 'Hayya Choco S'],
        'price' => 749000,
        'stock_on_hand' => 4,
    ]);
    $chocoS->optionValues()->sync([$ovChoco->id, $ovS->id]);

    $asset = Asset::factory()->create([
        'name' => 'Hayya Choco Photo',
        'disk' => 'public',
        'source_path' => 'assets/hayya-choco.jpg',
        'mime_type' => 'image/jpeg',
    ]);

    $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

    // Save 1: attach a media asset to Choco / S and save the product
    $firstEdit = Livewire::test(EditProduct::class, ['record' => $product->id]);
    $rows = $firstEdit->get('data.variant_rows');
    $chocoRowKey = collect($rows)->search(fn (array $row): bool => ($row['sku'] ?? '') === 'HAYYA-CHOCO-S');
    expect($chocoRowKey)->not->toBeFalse();

    $firstEdit
        ->set("data.variant_rows.{$chocoRowKey}.image_asset_id", $asset->id)
        ->call('save')
        ->assertHasNoFormErrors();

    $chocoAfterFirstSave = $chocoS->fresh('optionValues');
    expect($chocoAfterFirstSave)->not->toBeNull()
        ->and($chocoAfterFirstSave?->getTranslations('name'))->toBe(['id' => 'Hayya Choco S', 'en' => 'Hayya Choco S'])
        ->and($chocoAfterFirstSave?->image_asset_id)->toBe($asset->id)
        ->and($chocoAfterFirstSave?->optionValues->pluck('id')->sort()->values()->all())->toBe([$ovChoco->id, $ovS->id])
        ->and(OptionValue::query()->find($ovChoco->id)?->code)->toBe('#a68483');

    // Save 2: re-open EditProduct and save again (e.g. adding product-level media)
    $secondEdit = Livewire::test(EditProduct::class, ['record' => $product->id]);
    $secondRows = $secondEdit->get('data.variant_rows');
    $rehydratedChoco = collect($secondRows)->firstWhere('sku', 'HAYYA-CHOCO-S');
    expect($rehydratedChoco['label'] ?? null)->toBe('Choco / S');

    $secondEdit
        ->set('data.image_asset_id', $asset->id)
        ->call('save')
        ->assertHasNoFormErrors();

    $chocoAfterSecondSave = $chocoS->fresh('optionValues');
    expect($chocoAfterSecondSave?->getTranslations('name'))->toBe(['id' => 'Hayya Choco S', 'en' => 'Hayya Choco S'])
        ->and($chocoAfterSecondSave?->optionValues->pluck('id')->sort()->values()->all())->toBe([$ovChoco->id, $ovS->id]);
});

test('editing migrated products preserves empty-code option groups, unswatched colors, and simple variant names', function (): void {
    $black = ColorSwatch::query()->where('code', 'black')->firstOrFail();

    $product = Product::query()->create([
        'vendure_id' => '14',
        'slug' => 'khimar-legacy',
        'name' => ['id' => 'Khimar Legacy', 'en' => 'Khimar Legacy'],
        'is_enabled' => true,
    ]);

    $colorGroup = OptionGroup::query()->create([
        'vendure_id' => '32',
        'product_id' => $product->id,
        'code' => '',
        'name' => ['id' => 'Color', 'en' => 'Color'],
        'display_type' => 'color_swatch',
    ]);

    $ovBlack = OptionValue::query()->create([
        'vendure_id' => '70',
        'option_group_id' => $colorGroup->id,
        'code' => '#000000',
        'name' => ['id' => 'Black', 'en' => 'Black'],
        'color_hex' => '#000000',
        'color_swatch_id' => $black->id,
    ]);

    $ovIndigo = OptionValue::query()->create([
        'vendure_id' => '71',
        'option_group_id' => $colorGroup->id,
        'code' => 'indigo',
        'name' => ['id' => 'Indigo', 'en' => 'Indigo'],
        'color_swatch_id' => null,
    ]);

    $indigoVariant = ProductVariant::query()->create([
        'vendure_id' => '80',
        'product_id' => $product->id,
        'sku' => 'KHIMAR-LEGACY-INDIGO',
        'name' => ['id' => 'Khimar Indigo Special', 'en' => 'Khimar Indigo Special'],
        'price' => 250000,
        'stock_on_hand' => 5,
    ]);
    $indigoVariant->optionValues()->sync([$ovIndigo->id]);

    $simpleProduct = Product::query()->create([
        'vendure_id' => '15',
        'slug' => 'niqab-legacy',
        'name' => ['id' => 'Niqab Legacy', 'en' => 'Niqab Legacy'],
        'is_enabled' => true,
    ]);

    $simpleVariant = ProductVariant::query()->create([
        'vendure_id' => '81',
        'product_id' => $simpleProduct->id,
        'sku' => 'NIQAB-DEF',
        'name' => ['id' => 'Niqab Jetblack Edition', 'en' => 'Niqab Jetblack Edition'],
        'price' => 120000,
        'stock_on_hand' => 10,
    ]);

    $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->call('save')
        ->assertHasNoFormErrors();

    $refreshedIndigo = $indigoVariant->fresh('optionValues');
    expect($refreshedIndigo?->getTranslations('name'))->toBe(['id' => 'Khimar Indigo Special', 'en' => 'Khimar Indigo Special'])
        ->and($refreshedIndigo?->optionValues->pluck('id')->all())->toBe([$ovIndigo->id])
        ->and(OptionGroup::query()->find($colorGroup->id)?->code)->toBe('color')
        ->and(OptionValue::query()->find($ovBlack->id)?->code)->toBe('#000000');

    Livewire::test(EditProduct::class, ['record' => $simpleProduct->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($simpleVariant->fresh()?->getTranslations('name'))->toBe([
        'id' => 'Niqab Jetblack Edition',
        'en' => 'Niqab Jetblack Edition',
    ]);
});

test('editing a product with duplicate option values sharing the same color swatch deduplicates ids and saves cleanly', function (): void {
    $mocaBlack = ColorSwatch::query()->firstOrCreate(
        ['code' => 'moca-black'],
        ['name' => 'Moca Black', 'hex' => '#B89F86', 'colors' => ['#B89F86', '#000000']],
    );

    $product = Product::query()->create([
        'vendure_id' => '10',
        'slug' => 'huma-dup',
        'name' => ['id' => 'Huma', 'en' => 'Huma'],
        'is_enabled' => true,
    ]);

    $colorGroup = OptionGroup::query()->create([
        'vendure_id' => '18',
        'product_id' => $product->id,
        'code' => 'color',
        'name' => ['id' => 'Warna', 'en' => 'Color'],
        'display_type' => 'color_swatch',
    ]);

    $primaryValue = OptionValue::query()->create([
        'vendure_id' => '88',
        'option_group_id' => $colorGroup->id,
        'code' => '#b89f86/#000000',
        'name' => ['id' => 'Moca Black', 'en' => 'Moca Black'],
        'color_hex' => '#B89F86',
        'color_hexes' => ['#B89F86', '#000000'],
        'color_swatch_id' => $mocaBlack->id,
    ]);

    $duplicateOrphan = OptionValue::query()->create([
        'vendure_id' => '121',
        'option_group_id' => $colorGroup->id,
        'code' => '#b89f86/#000000',
        'name' => ['id' => 'Moca Black', 'en' => 'Moca Black'],
        'color_hex' => '#B89F86',
        'color_hexes' => ['#B89F86', '#000000'],
        'color_swatch_id' => $mocaBlack->id,
    ]);

    $variant = ProductVariant::query()->create([
        'vendure_id' => '163',
        'product_id' => $product->id,
        'sku' => 'HUMA-MOCA-BLACK-S',
        'name' => ['id' => 'Huma Black Moca S', 'en' => 'Huma Black Moca S'],
        'price' => 449000,
        'stock_on_hand' => 3,
    ]);
    $variant->optionValues()->sync([$primaryValue->id]);

    $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(OptionValue::query()->where('option_group_id', $colorGroup->id)->count())->toBe(1)
        ->and(OptionValue::query()->find($duplicateOrphan->id))->toBeNull()
        ->and($variant->fresh('optionValues')?->optionValues->pluck('id')->all())->toBe([$primaryValue->id]);
});

test('quick combine swatch naming follows space-separated vendure format', function (): void {
    $mauve = ColorSwatch::query()->where('code', 'mauve')->firstOrFail();
    $moss = ColorSwatch::query()->where('code', 'moss')->firstOrFail();

    ColorSwatch::query()->updateOrCreate(
        ['code' => 'mauve-moss'],
        ['name' => 'Mauve Moss', 'hex' => '#786D75', 'colors' => ['#786D75', '#9C8D86']],
    );

    $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

    Livewire::test(CreateColorSwatch::class)
        ->fillForm(['combine_swatch_ids' => [$mauve->id, $moss->id]])
        ->assertFormSet([
            'name' => 'Mauve Moss',
            'code' => 'mauve-moss',
        ]);
});
