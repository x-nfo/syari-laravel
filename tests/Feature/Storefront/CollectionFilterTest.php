<?php

use App\Enums\PromotionType;
use App\Models\Collection;
use App\Models\ColorSwatch;
use App\Models\OptionGroup;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;

test('collection filters by price, color, size with fashion ordering and variant-level stock matching', function (): void {
    $collection = Collection::query()->create([
        'slug' => 'abaya-series',
        'name' => ['id' => 'Abaya Series', 'en' => 'Abaya Series'],
        'is_active' => true,
    ]);

    // Product 1: Abaya A — Mauve M (in stock, Rp 400k -> auto promo Rp 100k off => Rp 300k), Black L (out of stock)
    $productA = Product::query()->create([
        'slug' => 'abaya-a',
        'name' => ['id' => 'Abaya A', 'en' => 'Abaya A'],
        'is_enabled' => true,
        'is_featured' => true,
    ]);
    $productA->collections()->attach($collection->id);

    $colorGroupA = OptionGroup::query()->create([
        'product_id' => $productA->id,
        'code' => 'color',
        'name' => ['id' => 'Warna', 'en' => 'Color'],
        'display_type' => 'color_swatch',
    ]);
    $mauveA = OptionValue::query()->create([
        'option_group_id' => $colorGroupA->id,
        'code' => 'mauve',
        'name' => ['id' => 'Mauve', 'en' => 'Mauve'],
        'color_hex' => '#B784A7',
    ]);
    $blackA = OptionValue::query()->create([
        'option_group_id' => $colorGroupA->id,
        'code' => 'hitam',
        'name' => ['id' => 'Hitam', 'en' => 'Black'],
        'color_hex' => '#111111',
    ]);

    $sizeGroupA = OptionGroup::query()->create([
        'product_id' => $productA->id,
        'code' => 'size',
        'name' => ['id' => 'Ukuran', 'en' => 'Size'],
        'display_type' => 'pill',
    ]);
    $sizeMA = OptionValue::query()->create([
        'option_group_id' => $sizeGroupA->id,
        'code' => 'm',
        'name' => ['id' => 'M', 'en' => 'M'],
    ]);
    $sizeLA = OptionValue::query()->create([
        'option_group_id' => $sizeGroupA->id,
        'code' => 'l',
        'name' => ['id' => 'L', 'en' => 'L'],
    ]);

    $varAMauveM = ProductVariant::query()->create([
        'product_id' => $productA->id,
        'sku' => 'ABA-MAUVE-M',
        'name' => ['id' => 'Mauve / M', 'en' => 'Mauve / M'],
        'price' => 400000,
        'stock_on_hand' => 5,
    ]);
    $varAMauveM->optionValues()->attach([$mauveA->id, $sizeMA->id]);

    $varABlackL = ProductVariant::query()->create([
        'product_id' => $productA->id,
        'sku' => 'ABA-BLK-L',
        'name' => ['id' => 'Hitam / L', 'en' => 'Black / L'],
        'price' => 400000,
        'stock_on_hand' => 0,
    ]);
    $varABlackL->optionValues()->attach([$blackA->id, $sizeLA->id]);

    // Auto promotion dropping Abaya A from Rp 400k to Rp 300k
    Promotion::query()->create([
        'name' => 'Diskon Abaya A',
        'type' => PromotionType::SpecificProductsFixedItem,
        'discount_value' => 100000,
        'target_product_ids' => [$productA->id],
        'is_active' => true,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addDay(),
    ]);

    // Product 2: Abaya B — Mauve XL (in stock, Rp 650k), Hitam S (in stock, Rp 650k)
    // Notice: has Mauve AND has S, but NOT Mauve+S on the same variant!
    $productB = Product::query()->create([
        'slug' => 'abaya-b',
        'name' => ['id' => 'Abaya B', 'en' => 'Abaya B'],
        'is_enabled' => true,
        'is_featured' => true,
    ]);
    $productB->collections()->attach($collection->id);

    $colorGroupB = OptionGroup::query()->create([
        'product_id' => $productB->id,
        'code' => 'color',
        'name' => ['id' => 'Warna', 'en' => 'Color'],
        'display_type' => 'color_swatch',
    ]);
    $mauveB = OptionValue::query()->create([
        'option_group_id' => $colorGroupB->id,
        'code' => 'mauve',
        'name' => ['id' => 'Mauve', 'en' => 'Mauve'],
        'color_hex' => '#B784A7',
    ]);
    $blackB = OptionValue::query()->create([
        'option_group_id' => $colorGroupB->id,
        'code' => 'hitam',
        'name' => ['id' => 'Hitam', 'en' => 'Black'],
        'color_hex' => '#111111',
    ]);

    $sizeGroupB = OptionGroup::query()->create([
        'product_id' => $productB->id,
        'code' => 'size',
        'name' => ['id' => 'Ukuran', 'en' => 'Size'],
        'display_type' => 'pill',
    ]);
    $sizeSB = OptionValue::query()->create([
        'option_group_id' => $sizeGroupB->id,
        'code' => 's',
        'name' => ['id' => 'S', 'en' => 'S'],
    ]);
    $sizeXLB = OptionValue::query()->create([
        'option_group_id' => $sizeGroupB->id,
        'code' => 'xl',
        'name' => ['id' => 'XL', 'en' => 'XL'],
    ]);

    $varBMauveXL = ProductVariant::query()->create([
        'product_id' => $productB->id,
        'sku' => 'ABB-MAUVE-XL',
        'name' => ['id' => 'Mauve / XL', 'en' => 'Mauve / XL'],
        'price' => 650000,
        'stock_on_hand' => 4,
    ]);
    $varBMauveXL->optionValues()->attach([$mauveB->id, $sizeXLB->id]);

    $varBBlackS = ProductVariant::query()->create([
        'product_id' => $productB->id,
        'sku' => 'ABB-BLK-S',
        'name' => ['id' => 'Hitam / S', 'en' => 'Black / S'],
        'price' => 650000,
        'stock_on_hand' => 4,
    ]);
    $varBBlackS->optionValues()->attach([$blackB->id, $sizeSB->id]);

    // 1. Unfiltered collection returns dynamic facets with fashion size ordering (S -> M -> XL; L excluded because out-of-stock)
    $this->get('/id/collections/abaya-series')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('products', 2)
            ->where('totalProducts', 2)
            ->where('filterOptions.sizes.0.key', 's')
            ->where('filterOptions.sizes.1.key', 'm')
            ->where('filterOptions.sizes.2.key', 'xl')
            ->has('filterOptions.sizes', 3)
            ->where('filterOptions.colors.0.key', 'mauve')
            ->where('filterOptions.colors.0.count', 2));

    // 2. Price filter respects effective post-promo price (Abaya A is Rp 300k after auto promo, so max_price=350000 matches it)
    $this->get('/id/collections/abaya-series?max_price=350000')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('products', 1)
            ->where('products.0.slug', 'abaya-a')
            ->where('filters.max_price', 350000));

    // 3. Variant-level Color + Size intersection: Mauve + S does NOT exist on any single variant -> 0 products
    $this->get('/id/collections/abaya-series?colors=mauve&sizes=s')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('products', 0));

    // 4. Out-of-stock size L excluded when filtering sizes=l
    $this->get('/id/collections/abaya-series?sizes=l')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('products', 0));

    // 5. Multi-select OR within sizes (m,xl) matches both products
    $this->get('/id/collections/abaya-series?sizes=m,xl&sort=price_desc')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('products', 2)
            ->where('products.0.slug', 'abaya-b')
            ->where('products.1.slug', 'abaya-a'));

    // 6. Highlights page supports the same filtering
    $this->get('/id/highlights?colors=hitam&sizes=s')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('baseUrl', '/id/highlights')
            ->has('products', 1)
            ->where('products.0.slug', 'abaya-b'));
});

test('color filter keeps duplicate-named swatches separate by swatch code', function (): void {
    $collection = Collection::query()->create([
        'slug' => 'dusty-series',
        'name' => ['id' => 'Dusty Series', 'en' => 'Dusty Series'],
        'is_active' => true,
    ]);

    $swatches = [
        ColorSwatch::query()->create([
            'name' => 'Dusty Pink',
            'code' => 'dusty-pink-shade-1',
            'colors' => ['#D8A7B1'],
        ]),
        ColorSwatch::query()->create([
            'name' => 'Dusty Pink',
            'code' => 'dusty-pink-shade-2',
            'colors' => ['#C98E9A'],
        ]),
        ColorSwatch::query()->create([
            'name' => 'Dusty Pink',
            'code' => 'dusty-pink-shade-3',
            'colors' => ['#B87784'],
        ]),
    ];

    foreach ($swatches as $index => $swatch) {
        $num = $index + 1;
        $product = Product::query()->create([
            'slug' => "dusty-abaya-{$num}",
            'name' => ['id' => "Dusty Abaya {$num}", 'en' => "Dusty Abaya {$num}"],
            'is_enabled' => true,
        ]);
        $product->collections()->attach($collection->id);

        $group = OptionGroup::query()->create([
            'product_id' => $product->id,
            'code' => 'color',
            'name' => ['id' => 'Warna', 'en' => 'Color'],
            'display_type' => 'color_swatch',
        ]);
        $value = OptionValue::query()->create([
            'option_group_id' => $group->id,
            'color_swatch_id' => $swatch->id,
            'code' => $swatch->code,
            'name' => ['id' => 'Dusty Pink', 'en' => 'Dusty Pink'],
            'color_hex' => $swatch->hex,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => "DST-{$num}",
            'name' => ['id' => 'Dusty Pink', 'en' => 'Dusty Pink'],
            'price' => 300000,
            'stock_on_hand' => 3,
        ]);
        $variant->optionValues()->attach([$value->id]);
    }

    $this->get('/id/collections/dusty-series')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('filterOptions.colors', 3)
            ->where('filterOptions.colors.0.key', 'dusty-pink-shade-1')
            ->where('filterOptions.colors.0.hex', '#D8A7B1')
            ->where('filterOptions.colors.1.key', 'dusty-pink-shade-2')
            ->where('filterOptions.colors.1.hex', '#C98E9A')
            ->where('filterOptions.colors.2.key', 'dusty-pink-shade-3')
            ->where('filterOptions.colors.2.hex', '#B87784'));

    $this->get('/id/collections/dusty-series?colors=dusty-pink-shade-2')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('products', 1)
            ->where('products.0.slug', 'dusty-abaya-2'));
});
