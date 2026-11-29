<?php

use App\Filament\Resources\SizeGuides\Schemas\SizeGuideForm;
use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SizeGuide;
use App\Services\SizeGuideResolver;
use Illuminate\Support\Facades\DB;

function makeSizeGuide(string $name): SizeGuide
{
    return SizeGuide::query()->create([
        'name' => $name,
        'unit_default' => 'cm',
        'columns' => ['Size', 'Lingkar Dada', 'Panjang Badan'],
        'rows' => [
            ['Size' => 'M', 'Lingkar Dada' => 100, 'Panjang Badan' => 70],
        ],
        'tolerance_note' => 'Toleransi ukuran ± 1–2 cm',
    ]);
}

function makeProductWithCollection(?SizeGuide $collectionGuide, ?SizeGuide $productGuide): Product
{
    $collection = Collection::query()->create([
        'slug' => 'gamis-'.uniqid(),
        'name' => ['id' => 'Gamis', 'en' => 'Dress'],
        'default_size_guide_id' => $collectionGuide?->id,
    ]);

    $product = Product::query()->create([
        'slug' => 'abaya-'.uniqid(),
        'name' => ['id' => 'Abaya', 'en' => 'Abaya'],
        'size_guide_id' => $productGuide?->id,
    ]);
    $product->collections()->attach($collection->id);

    ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'SKU-'.uniqid(),
        'name' => ['id' => 'M', 'en' => 'M'],
        'price' => 100000,
        'stock_on_hand' => 5,
    ]);

    return $product->fresh();
}

test('product override takes precedence over the category default', function (): void {
    $categoryGuide = makeSizeGuide('Kategori Default');
    $productGuide = makeSizeGuide('Produk Override');
    $product = makeProductWithCollection($categoryGuide, $productGuide);

    $resolved = app(SizeGuideResolver::class)->forProduct($product);

    expect($resolved?->id)->toBe($productGuide->id);
});

test('falls back to the category default when the product has no override', function (): void {
    $categoryGuide = makeSizeGuide('Kategori Default');
    $product = makeProductWithCollection($categoryGuide, null);

    $resolved = app(SizeGuideResolver::class)->forProduct($product);

    expect($resolved?->id)->toBe($categoryGuide->id);
});

test('returns null when both product and category size guides are missing', function (): void {
    $product = makeProductWithCollection(null, null);

    $resolved = app(SizeGuideResolver::class)->forProduct($product);

    expect($resolved)->toBeNull();
});

test('product page hides the size guide button when no guide resolves', function (): void {
    $product = makeProductWithCollection(null, null);

    $this->get("/id/products/{$product->slug}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('storefront/product')
            ->where('product.size_guide', null)
            ->where('product.size_guide_html', null));
});

test('product page exposes the resolved structured size guide payload', function (): void {
    $categoryGuide = makeSizeGuide('Kategori Default');
    $product = makeProductWithCollection($categoryGuide, null);

    $this->get("/id/products/{$product->slug}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('storefront/product')
            ->where('product.size_guide.id', $categoryGuide->id)
            ->where('product.size_guide.columns', ['Size', 'Lingkar Dada', 'Panjang Badan'])
            ->where('product.size_guide.tolerance_note', 'Toleransi ukuran ± 1–2 cm')
            ->has('product.size_guide.rows', 1));
});

test('resolving size guides during product listing does not trigger N+1 queries', function (): void {
    $guide = makeSizeGuide('Shared Guide');

    $products = collect(range(1, 5))->map(function (int $i) use ($guide): Product {
        $collection = Collection::query()->create([
            'slug' => "col-{$i}",
            'name' => ['id' => "Koleksi {$i}", 'en' => "Collection {$i}"],
            'default_size_guide_id' => $guide->id,
        ]);

        $product = Product::query()->create([
            'slug' => "prod-{$i}",
            'name' => ['id' => "Produk {$i}", 'en' => "Product {$i}"],
        ]);
        $product->collections()->attach($collection->id);

        return $product;
    });

    $loaded = Product::query()
        ->with(SizeGuideResolver::EAGER_RELATIONS)
        ->whereIn('id', $products->pluck('id'))
        ->get();

    DB::enableQueryLog();
    $resolver = app(SizeGuideResolver::class);

    foreach ($loaded as $product) {
        $resolver->forProduct($product);
    }

    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queryCount)->toBe(0);
    foreach ($loaded as $product) {
        expect($resolver->forProduct($product)?->id)->toBe($guide->id);
    }
});

test('admin dynamic table builder persists dimensions and rows in the structured format', function (): void {
    $payload = [
        'name' => 'Kemeja Oversized',
        'unit_default' => 'cm',
        'tolerance_note' => 'Toleransi ± 1 cm',
        'measurement_columns' => [
            ['label' => 'Lingkar Dada'],
            ['label' => 'Panjang Badan'],
        ],
        'measurement_rows' => [
            ['Size' => 'M', 'lingkar_dada__Lingkar Dada' => '104', 'panjang_badan__Panjang Badan' => '72'],
            ['Size' => 'L', 'lingkar_dada__Lingkar Dada' => '110', 'panjang_badan__Panjang Badan' => '74'],
        ],
    ];

    $record = SizeGuideForm::dehydrateToRecord($payload);

    expect($record['columns'])->toBe(['Size', 'Lingkar Dada', 'Panjang Badan'])
        ->and($record['rows'])->toHaveCount(2)
        ->and($record['rows'][0])->toBe(['Size' => 'M', 'Lingkar Dada' => 104.0, 'Panjang Badan' => 72.0]);

    $guide = SizeGuide::query()->create($record);
    $rehydrated = SizeGuideForm::hydrateFromRecord($guide->toArray());

    expect($rehydrated['measurement_columns'])->toBe([['label' => 'Lingkar Dada'], ['label' => 'Panjang Badan']])
        ->and($rehydrated['measurement_rows'][1]['lingkar_dada__Lingkar Dada'])->toBe('110');
});
