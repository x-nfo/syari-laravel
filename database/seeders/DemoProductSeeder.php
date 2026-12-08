<?php

namespace Database\Seeders;

use App\Models\Collection;
use App\Models\ColorSwatch;
use App\Models\Facet;
use App\Models\FacetValue;
use App\Models\OptionGroup;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Sample modest-fashion catalog so the storefront, admin panels, and cart flows
 * can be exercised without the legacy Vendure dump. Idempotent: re-run safely.
 */
class DemoProductSeeder extends Seeder
{
    public function run(): void
    {
        $collections = $this->seedCollections();
        $materialValues = $this->seedMaterialFacet();

        $sizes = ['S', 'M', 'L', 'XL'];

        $products = [
            [
                'slug' => 'hijab-pashmina-premium',
                'name' => ['id' => 'Hijab Pashmina Premium', 'en' => 'Premium Pashmina Hijab'],
                'description' => [
                    'id' => 'Pashmina lembut dari bahan babydoll, jatuh sempurna dan tidak panas. Cocok untuk aktivitas harian maupun acara formal.',
                    'en' => 'Soft babydoll pashmina that drapes beautifully and stays cool. Perfect for daily wear or formal occasions.',
                ],
                'collection' => $collections['hijab'],
                'material' => $materialValues['babydoll'],
                'colors' => [
                    ['code' => 'mocha', 'name' => ['id' => 'Mocha', 'en' => 'Mocha']],
                    ['code' => 'dusty-pink', 'name' => ['id' => 'Dusty Pink', 'en' => 'Dusty Pink']],
                ],
                'base_price' => 89000,
                'weight' => 250,
                'is_featured' => true,
                'sizes' => ['S', 'M', 'L'],
            ],
            [
                'slug' => 'gamis-a-line-zaira',
                'name' => ['id' => 'Gamis A-Line Zaira', 'en' => 'Zaira A-Line Dress'],
                'description' => [
                    'id' => 'Gamis A-line potongan longgar dengan detail kerah shanghai. Berbahan rayon premium yang adem.',
                    'en' => 'Loose A-line dress with a mandarin collar. Cut from premium breathable rayon.',
                ],
                'collection' => $collections['gamis'],
                'material' => $materialValues['rayon'],
                'colors' => [
                    ['code' => 'espresso', 'name' => ['id' => 'Espresso', 'en' => 'Espresso']],
                    ['code' => 'sage-green', 'name' => ['id' => 'Sage Green', 'en' => 'Sage Green']],
                    ['code' => 'navy', 'name' => ['id' => 'Navy', 'en' => 'Navy']],
                ],
                'base_price' => 245000,
                'weight' => 450,
                'is_featured' => true,
                'sizes' => $sizes,
            ],
            [
                'slug' => 'outer-cardigan-lana',
                'name' => ['id' => 'Outer Cardigan Lana', 'en' => 'Lana Cardigan Outer'],
                'description' => [
                    'id' => 'Cardigan outerwangi dengan kancing depan, melengkapi tampilan syari. Bahan linen ringan.',
                    'en' => 'Button-front cardigan that completes a modest look. Lightweight linen.',
                ],
                'collection' => $collections['outer'],
                'material' => $materialValues['linen'],
                'colors' => [
                    ['code' => 'ivory', 'name' => ['id' => 'Ivory', 'en' => 'Ivory']],
                    ['code' => 'taupe', 'name' => ['id' => 'Taupe', 'en' => 'Taupe']],
                ],
                'base_price' => 189000,
                'weight' => 350,
                'is_featured' => false,
                'sizes' => ['M', 'L', 'XL'],
            ],
            [
                'slug' => 'inner-hijab-elsa',
                'name' => ['id' => 'Inner Hijab Elsa', 'en' => 'Elsa Inner Hijab'],
                'description' => [
                    'id' => 'Inner hijab perlengan dengan tutup dada, bahan jersey menyerap keringat. Tidak transparan.',
                    'en' => 'Chest-coverage inner hijab in moisture-wicking jersey. Opaque and comfortable.',
                ],
                'collection' => $collections['inner'],
                'material' => $materialValues['jersey'],
                'colors' => [
                    ['code' => 'black', 'name' => ['id' => 'Black', 'en' => 'Black']],
                    ['code' => 'broken-white', 'name' => ['id' => 'Broken White', 'en' => 'Broken White']],
                ],
                'base_price' => 49000,
                'weight' => 120,
                'is_featured' => false,
                'sizes' => ['S', 'M', 'L'],
            ],
        ];

        foreach ($products as $data) {
            $this->seedProduct($data, $sizes);
        }
    }

    /**
     * @return array<string, Collection>
     */
    private function seedCollections(): array
    {
        $defs = [
            'hijab' => ['id' => 'Hijab', 'en' => 'Hijab'],
            'gamis' => ['id' => 'Gamis', 'en' => 'Dresses'],
            'outer' => ['id' => 'Outer', 'en' => 'Outers'],
            'inner' => ['id' => 'Inner', 'en' => 'Inners'],
        ];

        $out = [];
        $order = 0;
        foreach ($defs as $key => $name) {
            $out[$key] = Collection::query()->updateOrCreate(
                ['slug' => $key],
                [
                    'name' => ['id' => $name['id'], 'en' => $name['en']],
                    'description' => null,
                    'sort_order' => $order++,
                    'is_active' => true,
                ],
            );
        }

        return $out;
    }

    /**
     * @return array<string, FacetValue>
     */
    private function seedMaterialFacet(): array
    {
        $facet = Facet::query()->firstOrCreate(
            ['code' => 'material'],
            ['name' => ['id' => 'Bahan', 'en' => 'Material']],
        );

        $materials = [
            'babydoll' => ['id' => 'Babydoll', 'en' => 'Babydoll'],
            'rayon' => ['id' => 'Rayon Premium', 'en' => 'Premium Rayon'],
            'linen' => ['id' => 'Linen', 'en' => 'Linen'],
            'jersey' => ['id' => 'Jersey', 'en' => 'Jersey'],
        ];

        $out = [];
        foreach ($materials as $code => $name) {
            $out[$code] = FacetValue::query()->firstOrCreate(
                ['facet_id' => $facet->id, 'code' => $code],
                ['name' => ['id' => $name['id'], 'en' => $name['en']]],
            );
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $allSizes
     */
    private function seedProduct(array $data, array $allSizes): void
    {
        $product = Product::query()->updateOrCreate(
            ['slug' => $data['slug']],
            [
                'name' => $data['name'],
                'description' => $data['description'],
                'weight' => $data['weight'],
                'is_enabled' => true,
                'is_featured' => $data['is_featured'],
            ],
        );

        $product->collections()->sync([
            $data['collection']->id => ['sort_order' => 0],
        ]);

        $product->facetValues()->sync([$data['material']->id]);

        $colorGroup = OptionGroup::query()->updateOrCreate(
            ['product_id' => $product->id, 'code' => 'color'],
            ['name' => ['id' => 'Warna', 'en' => 'Color'], 'display_type' => 'swatch'],
        );

        $sizeGroup = OptionGroup::query()->updateOrCreate(
            ['product_id' => $product->id, 'code' => 'size'],
            ['name' => ['id' => 'Ukuran', 'en' => 'Size'], 'display_type' => 'pill'],
        );

        // Option values are scoped to the option group, which is scoped to the product.
        $colorValues = [];
        foreach ($data['colors'] as $color) {
            $swatch = ColorSwatch::query()->where('code', $color['code'])->first();

            $colorValues[$color['code']] = OptionValue::query()->updateOrCreate(
                ['option_group_id' => $colorGroup->id, 'code' => $color['code']],
                [
                    'name' => $color['name'],
                    'color_hex' => $swatch?->hex,
                    'color_hexes' => $swatch?->colors,
                    'color_swatch_id' => $swatch?->id,
                ],
            );
        }

        $sizeValues = [];
        foreach ($allSizes as $size) {
            $sizeValues[$size] = OptionValue::query()->updateOrCreate(
                ['option_group_id' => $sizeGroup->id, 'code' => Str::lower($size)],
                ['name' => ['id' => $size, 'en' => $size]],
            );
        }

        $skuBase = strtoupper(str_replace('-', '', $data['slug']));
        $priceTier = 0;
        foreach ($data['colors'] as $color) {
            $price = $data['base_price'] + ($priceTier * 5000);
            $compareAt = $price > 100000 ? (int) round($price * 1.15) : null;
            $priceTier++;

            foreach ($data['sizes'] as $size) {
                $sizeValue = $sizeValues[$size];
                $colorValue = $colorValues[$color['code']];
                $sku = $skuBase.'-'.strtoupper($color['code']).'-'.$size;

                $variant = ProductVariant::query()->updateOrCreate(
                    ['sku' => $sku],
                    [
                        'product_id' => $product->id,
                        'name' => [
                            'id' => $data['name']['id'].' - '.$color['name']['id'].' - '.$size,
                            'en' => $data['name']['en'].' - '.$color['name']['en'].' - '.$size,
                        ],
                        'price' => $price,
                        'compare_at_price' => $compareAt,
                        'stock_on_hand' => rand(8, 40),
                        'track_inventory' => true,
                        'weight' => $data['weight'],
                        'is_enabled' => true,
                    ],
                );

                $variant->optionValues()->sync([$colorValue->id, $sizeValue->id]);
            }
        }
    }
}
