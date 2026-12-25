<?php

namespace App\Services;

use App\Http\Controllers\Storefront\HomeController;
use App\Models\OptionGroup;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CollectionFilterService
{
    /** @var array<string, int> */
    private const array SIZE_SORT_ORDER = [
        'xxs' => 10,
        'xs' => 20,
        's' => 30,
        'sm' => 35,
        's-m' => 35,
        'm' => 40,
        'ml' => 45,
        'm-l' => 45,
        'l' => 50,
        'l-xl' => 55,
        'xl' => 60,
        'xxl' => 70,
        '2xl' => 70,
        'xxxl' => 80,
        '3xl' => 80,
        '4xl' => 90,
        '5xl' => 100,
        'all-size' => 200,
        'allsize' => 200,
        'one-size' => 210,
        'free-size' => 220,
        'standar' => 230,
        'standard' => 230,
        'jumbo' => 240,
    ];

    public function __construct(
        private readonly PromotionService $promotionService,
    ) {}

    /**
     * @param  Builder<Product>  $baseQuery
     * @param  EloquentCollection<int, Promotion>  $activePromotions
     * @return array{
     *     products: list<array<string, mixed>>,
     *     totalProducts: int,
     *     sort: string,
     *     filters: array{
     *         colors: list<string>,
     *         sizes: list<string>,
     *         min_price: int|null,
     *         max_price: int|null,
     *     },
     *     filterOptions: array{
     *         colors: list<array{
     *             key: string,
     *             label: string,
     *             hex: string|null,
     *             hexes: list<string>,
     *             swatch_image_url: string|null,
     *             count: int,
     *         }>,
     *         sizes: list<array{
     *             key: string,
     *             label: string,
     *             count: int,
     *         }>,
     *         price_range: array{min: int, max: int},
     *     }
     * }
     */
    public function resolve(
        Builder $baseQuery,
        Request $request,
        string $lang,
        EloquentCollection $activePromotions,
    ): array {
        $sort = (string) $request->query('sort', 'latest');
        if (! in_array($sort, ['latest', 'price_asc', 'price_desc'], true)) {
            $sort = 'latest';
        }

        $selectedColors = $this->parseStringList($request->query('colors'));
        $selectedSizes = $this->parseStringList($request->query('sizes'));
        $minPrice = $this->parsePriceBound($request->query('min_price'));
        $maxPrice = $this->parsePriceBound($request->query('max_price'));

        if ($minPrice !== null && $maxPrice !== null && $minPrice > $maxPrice) {
            [$minPrice, $maxPrice] = [$maxPrice, $minPrice];
        }

        /** @var EloquentCollection<int, Product> $catalogProducts */
        $catalogProducts = $baseQuery
            ->select([
                'products.id',
                'products.slug',
                'products.name',
                'products.image_path',
                'products.gallery_paths',
                'products.featured_asset_id',
                'products.image_asset_id',
                'products.is_enabled',
                'products.is_featured',
                'products.created_at',
            ])
            ->with([
                'featuredAsset',
                'imageAsset',
                'assets',
                'collections',
                'optionGroups.values.colorSwatch',
                'variants' => static fn ($q) => $q
                    ->where('is_enabled', true)
                    ->with(['optionValues.optionGroup', 'optionValues.colorSwatch'])
                    ->orderBy('price'),
            ])
            ->latest('products.created_at')
            ->get();

        $totalProducts = $catalogProducts->count();

        /** @var array<string, array{key: string, label: string, hex: string|null, hexes: list<string>, swatch_image_url: string|null, product_ids: array<int, true>}> $colorFacets */
        $colorFacets = [];
        /** @var array<string, array{key: string, label: string, product_ids: array<int, true>}> $sizeFacets */
        $sizeFacets = [];
        $observedPrices = [];

        $hasVariantOptionFilter = $selectedColors !== [] || $selectedSizes !== [];
        $matchedCards = [];

        foreach ($catalogProducts as $product) {
            /** @var array<int, array<string, mixed>> $variantPricings */
            $variantPricings = [];

            /** @var ProductVariant $variant */
            foreach ($product->variants as $variant) {
                $variantPricings[$variant->id] = $this->promotionService->resolveVariantPricing($variant, $product, $activePromotions);
            }

            $card = HomeController::formatProductCard($product, $lang, $activePromotions, $variantPricings);
            $cardPrice = (int) ($card['price'] ?? 0);
            if ($cardPrice > 0) {
                $observedPrices[] = $cardPrice;
            }

            // Collect product-level option group keys (fallback if variants don't link optionValues directly)
            $productColorKeys = [];
            $productSizeKeys = [];

            foreach ($product->optionGroups as $group) {
                $isColor = $this->isColorGroup($group);
                $isSize = ! $isColor && $this->isSizeGroup($group);

                if (! $isColor && ! $isSize) {
                    continue;
                }

                foreach ($group->values as $val) {
                    $label = trim((string) $val->getTranslation('name', $lang));
                    if ($label === '') {
                        $label = $val->code;
                    }
                    $key = $isColor ? $this->colorFacetKey($val, $label) : Str::slug($label);
                    if ($key === '') {
                        continue;
                    }

                    if ($isColor) {
                        $productColorKeys[$key] = true;
                    } elseif ($isSize) {
                        $productSizeKeys[$key] = true;
                    }
                }
            }

            // Inspect variants for accurate variant-level in-stock + price matching & in-stock color/size facets
            $variantMatched = false;
            $hasAnyVariantOptionLink = false;

            /** @var ProductVariant $variant */
            foreach ($product->variants as $variant) {
                $variantPricing = $variantPricings[$variant->id];
                $variantPrice = $variantPricing['price'];
                if ($variantPrice > 0) {
                    $observedPrices[] = $variantPrice;
                }

                $variantInStock = $variant->hasStockFor(1);
                $variantColorKeys = [];
                $variantSizeKeys = [];

                foreach ($variant->optionValues as $optVal) {
                    $hasAnyVariantOptionLink = true;
                    $group = $optVal->optionGroup;
                    if ($group === null) {
                        continue;
                    }

                    $isColor = $this->isColorGroup($group);
                    $isSize = ! $isColor && $this->isSizeGroup($group);

                    $label = trim((string) $optVal->getTranslation('name', $lang));
                    if ($label === '') {
                        $label = $optVal->code;
                    }
                    $key = $isColor ? $this->colorFacetKey($optVal, $label) : Str::slug($label);
                    if ($key === '') {
                        continue;
                    }

                    if ($isColor) {
                        $variantColorKeys[$key] = true;
                        if ($variantInStock) {
                            $this->registerColorFacet($colorFacets, $key, $label, $optVal, $product->id);
                        }
                    } elseif ($isSize) {
                        $variantSizeKeys[$key] = true;
                        if ($variantInStock) {
                            $this->registerSizeFacet($sizeFacets, $key, $label, $product->id);
                        }
                    }
                }

                if ($hasVariantOptionFilter && $variantInStock) {
                    $colorOk = $selectedColors === []
                        || array_intersect($selectedColors, array_keys($variantColorKeys)) !== [];
                    $sizeOk = $selectedSizes === []
                        || array_intersect($selectedSizes, array_keys($variantSizeKeys)) !== [];
                    $priceOk = ($minPrice === null || $variantPrice >= $minPrice)
                        && ($maxPrice === null || $variantPrice <= $maxPrice);

                    if ($colorOk && $sizeOk && $priceOk) {
                        $variantMatched = true;
                    }
                }
            }

            // If product defines option groups without variant-option links, register color/size facets when product is in stock
            if (! $hasAnyVariantOptionLink && (bool) ($card['in_stock'] ?? false)) {
                foreach ($product->optionGroups as $group) {
                    $isColor = $this->isColorGroup($group);
                    $isSize = ! $isColor && $this->isSizeGroup($group);
                    if (! $isColor && ! $isSize) {
                        continue;
                    }
                    foreach ($group->values as $val) {
                        $label = trim((string) $val->getTranslation('name', $lang));
                        if ($label === '') {
                            $label = $val->code;
                        }
                        $key = $isColor ? $this->colorFacetKey($val, $label) : Str::slug($label);
                        if ($key === '') {
                            continue;
                        }
                        if ($isColor) {
                            $this->registerColorFacet($colorFacets, $key, $label, $val, $product->id);
                        } else {
                            $this->registerSizeFacet($sizeFacets, $key, $label, $product->id);
                        }
                    }
                }
            }

            // Evaluate product inclusion
            if ($hasVariantOptionFilter) {
                if (! $variantMatched && ! $hasAnyVariantOptionLink && (bool) ($card['in_stock'] ?? false)) {
                    $colorOk = $selectedColors === []
                        || array_intersect($selectedColors, array_keys($productColorKeys)) !== [];
                    $sizeOk = $selectedSizes === []
                        || array_intersect($selectedSizes, array_keys($productSizeKeys)) !== [];
                    $priceOk = ($minPrice === null || $cardPrice >= $minPrice)
                        && ($maxPrice === null || $cardPrice <= $maxPrice);
                    $variantMatched = $colorOk && $sizeOk && $priceOk;
                }

                if (! $variantMatched) {
                    continue;
                }
            } else {
                if ($minPrice !== null && $cardPrice < $minPrice) {
                    continue;
                }
                if ($maxPrice !== null && $cardPrice > $maxPrice) {
                    continue;
                }
            }

            $matchedCards[] = $card;
        }

        if ($sort === 'price_asc') {
            usort($matchedCards, static fn (array $a, array $b): int => ((int) $a['price']) <=> ((int) $b['price']));
        } elseif ($sort === 'price_desc') {
            usort($matchedCards, static fn (array $a, array $b): int => ((int) $b['price']) <=> ((int) $a['price']));
        }

        $colorOptions = array_values(array_map(
            static fn (array $entry): array => [
                'key' => $entry['key'],
                'label' => $entry['label'],
                'hex' => $entry['hex'],
                'hexes' => $entry['hexes'],
                'swatch_image_url' => $entry['swatch_image_url'],
                'count' => count($entry['product_ids']),
            ],
            $colorFacets,
        ));
        usort($colorOptions, static function (array $a, array $b): int {
            if ($a['count'] !== $b['count']) {
                return $b['count'] <=> $a['count'];
            }

            return strcmp($a['label'], $b['label']);
        });

        $sizeOptions = array_values(array_map(
            static fn (array $entry): array => [
                'key' => $entry['key'],
                'label' => $entry['label'],
                'count' => count($entry['product_ids']),
            ],
            $sizeFacets,
        ));
        usort($sizeOptions, static function (array $a, array $b): int {
            $rankA = self::SIZE_SORT_ORDER[$a['key']] ?? 500;
            $rankB = self::SIZE_SORT_ORDER[$b['key']] ?? 500;
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            return strnatcasecmp($a['label'], $b['label']);
        });

        $rangeMin = $observedPrices !== [] ? (int) (floor(min($observedPrices) / 10000) * 10000) : 0;
        $rangeMax = $observedPrices !== [] ? (int) (ceil(max($observedPrices) / 10000) * 10000) : 1000000;

        return [
            'products' => $matchedCards,
            'totalProducts' => $totalProducts,
            'sort' => $sort,
            'filters' => [
                'colors' => $selectedColors,
                'sizes' => $selectedSizes,
                'min_price' => $minPrice,
                'max_price' => $maxPrice,
            ],
            'filterOptions' => [
                'colors' => $colorOptions,
                'sizes' => $sizeOptions,
                'price_range' => [
                    'min' => $rangeMin,
                    'max' => max($rangeMin, $rangeMax),
                ],
            ],
        ];
    }

    /**
     * @param  array<string, array{key: string, label: string, hex: string|null, hexes: list<string>, swatch_image_url: string|null, product_ids: array<int, true>}>  $colorFacets
     */
    private function registerColorFacet(
        array &$colorFacets,
        string $key,
        string $label,
        OptionValue $val,
        int $productId,
    ): void {
        $hexes = array_values($val->resolvedColorHexes());
        $hex = $hexes[0] ?? null;
        $swatchImg = $val->resolvedSwatchImageUrl();

        if (! isset($colorFacets[$key])) {
            $colorFacets[$key] = [
                'key' => $key,
                'label' => $label,
                'hex' => $hex,
                'hexes' => $hexes,
                'swatch_image_url' => $swatchImg,
                'product_ids' => [],
            ];
        } else {
            if ($colorFacets[$key]['hex'] === null && $hex !== null) {
                $colorFacets[$key]['hex'] = $hex;
                $colorFacets[$key]['hexes'] = $hexes;
            }
            if ($colorFacets[$key]['swatch_image_url'] === null && $swatchImg !== null) {
                $colorFacets[$key]['swatch_image_url'] = $swatchImg;
            }
        }

        $colorFacets[$key]['product_ids'][$productId] = true;
    }

    /**
     * @param  array<string, array{key: string, label: string, product_ids: array<int, true>}>  $sizeFacets
     */
    private function registerSizeFacet(
        array &$sizeFacets,
        string $key,
        string $label,
        int $productId,
    ): void {
        if (! isset($sizeFacets[$key])) {
            $sizeFacets[$key] = [
                'key' => $key,
                'label' => $label,
                'product_ids' => [],
            ];
        }

        $sizeFacets[$key]['product_ids'][$productId] = true;
    }

    private function colorFacetKey(OptionValue $val, string $label): string
    {
        $swatchCode = trim((string) ($val->colorSwatch?->code ?? ''));
        if ($swatchCode !== '') {
            return Str::slug($swatchCode);
        }

        $valueCode = trim((string) $val->code);
        if ($valueCode !== '') {
            return Str::slug($valueCode);
        }

        return Str::slug($label);
    }

    private function isColorGroup(OptionGroup $group): bool
    {
        if (in_array($group->display_type, ['color_swatch', 'variant_image'], true)) {
            return true;
        }

        $haystack = strtolower($group->code.' '.(string) $group->getTranslation('name', 'en').' '.(string) $group->getTranslation('name', 'id'));

        return preg_match('/color|colour|shade|warna/i', $haystack) === 1;
    }

    private function isSizeGroup(OptionGroup $group): bool
    {
        $haystack = strtolower($group->code.' '.(string) $group->getTranslation('name', 'en').' '.(string) $group->getTranslation('name', 'id'));

        return preg_match('/size|ukuran/i', $haystack) === 1;
    }

    /**
     * @return list<string>
     */
    private function parseStringList(mixed $raw): array
    {
        if (is_string($raw)) {
            $items = explode(',', $raw);
        } elseif (is_array($raw)) {
            $items = $raw;
        } else {
            return [];
        }

        $normalized = [];
        foreach ($items as $item) {
            if (! is_scalar($item)) {
                continue;
            }
            $slug = Str::slug(trim((string) $item));
            if ($slug !== '' && ! in_array($slug, $normalized, true)) {
                $normalized[] = $slug;
            }
        }

        return $normalized;
    }

    private function parsePriceBound(mixed $raw): ?int
    {
        if (! is_scalar($raw)) {
            return null;
        }
        $clean = preg_replace('/[^\d]/', '', (string) $raw);
        if ($clean === null || $clean === '') {
            return null;
        }
        $val = (int) $clean;

        return $val >= 0 ? $val : null;
    }
}
