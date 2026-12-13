<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Collection;
use App\Models\OptionGroup;
use App\Models\OptionValue;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\WishlistItem;
use App\Services\CartService;
use App\Services\CollectionFilterService;
use App\Services\ProductReviewService;
use App\Services\PromotionService;
use App\Services\SizeGuideResolver;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function __construct(
        private readonly PromotionService $promotionService,
        private readonly CollectionFilterService $collectionFilterService,
        private readonly ProductReviewService $productReviewService,
        private readonly SizeGuideResolver $sizeGuideResolver,
    ) {}

    public function collection(Request $request, string $lang, string $slug): Response
    {
        $activePromotions = $this->promotionService->activeCatalogPromotions();

        if ($slug === 'all') {
            $collectionData = [
                'slug' => 'all',
                'name' => $lang === 'en' ? 'All Collections' : 'Semua Koleksi',
                'description' => null,
            ];
            $query = Product::query()->where('is_enabled', true);
        } else {
            $collection = Collection::query()
                ->where('slug', $slug)
                ->where('is_active', true)
                ->firstOrFail();

            $rawCollectionDesc = $collection->getTranslation('description', $lang);

            $collectionData = [
                'slug' => $collection->slug,
                'name' => (string) $collection->getTranslation('name', $lang),
                'description' => is_string($rawCollectionDesc) && $rawCollectionDesc !== ''
                    ? Str::sanitizeHtml($rawCollectionDesc)
                    : null,
            ];
            $query = Product::query()
                ->where('is_enabled', true)
                ->whereHas('collections', static fn ($q) => $q->where('collections.id', $collection->id));
        }

        $resolved = $this->collectionFilterService->resolve($query, $request, $lang, $activePromotions);

        return Inertia::render('storefront/collection', [
            'collection' => $collectionData,
            'baseUrl' => "/{$lang}/collections/{$slug}",
            'products' => $resolved['products'],
            'totalProducts' => $resolved['totalProducts'],
            'sort' => $resolved['sort'],
            'filters' => $resolved['filters'],
            'filterOptions' => $resolved['filterOptions'],
        ]);
    }

    public function product(Request $request, string $lang, string $slug): Response
    {
        $activePromotions = $this->promotionService->activeCatalogPromotions();

        $product = Product::query()
            ->with([
                'featuredAsset',
                'imageAsset',
                'assets',
                'collections',
                'sizeGuide',
                'collections.defaultSizeGuide',
                'facetValues.facet',
                'optionGroups.values.colorSwatch',
                'variants' => static fn ($q) => $q->where('is_enabled', true)->with(['featuredAsset', 'imageAsset', 'optionValues.optionGroup', 'facetValues']),
            ])
            ->where('slug', $slug)
            ->where('is_enabled', true)
            ->firstOrFail();

        $images = $product->galleryUrls();
        $availablePromos = $this->promotionService->availablePromotionsForProduct($product, $activePromotions);
        $relatedProducts = $this->resolveRelatedProducts($product, $lang, $activePromotions);

        $user = $request->user();
        $variantIds = $product->variants->pluck('id')->all();
        $wishlistedVariantIds = ($user !== null && $variantIds !== [])
            ? WishlistItem::query()
                ->where('user_id', $user->id)
                ->whereIn('product_variant_id', $variantIds)
                ->pluck('product_variant_id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all()
            : [];

        /** @var list<array{id: int, variant_id: int, quantity: int}> $cartItems */
        $cartItems = [];
        if ($variantIds !== []) {
            $cartToken = $request->hasSession() ? $request->session()->get(CartService::SESSION_KEY) : null;
            $activeCart = null;
            if ($user !== null) {
                $activeCart = Cart::query()->where('user_id', $user->id)->first();
            } elseif (is_string($cartToken) && $cartToken !== '') {
                $activeCart = Cart::query()
                    ->where('session_id', $cartToken)
                    ->whereNull('user_id')
                    ->first();
            }

            if ($activeCart !== null) {
                $cartItems = $activeCart->items()
                    ->whereIn('product_variant_id', $variantIds)
                    ->get(['id', 'product_variant_id', 'quantity'])
                    ->map(static fn (CartItem $item): array => [
                        'id' => (int) $item->id,
                        'variant_id' => (int) $item->product_variant_id,
                        'quantity' => (int) $item->quantity,
                    ])
                    ->values()
                    ->all();
            }
        }

        $materialFacet = $product->facetValues->first(static function ($fv): bool {
            $facet = $fv->facet;
            $code = $facet !== null ? strtolower($facet->code) : '';

            return in_array($code, ['material', 'bahan', 'fabric'], true);
        });

        $sizeGuidePage = Page::findPublishedCached('size-guide');

        $sizeGuide = $this->sizeGuideResolver->presentationForProduct($product);

        // One photo per color option value, shared by every size of that color.
        // Sizes without their own photo inherit the color photo before falling back to the product gallery.
        $colorGroupIds = $product->optionGroups
            ->filter(static fn (OptionGroup $group): bool => in_array($group->display_type ?: 'pill', ['color_swatch', 'variant_image'], true)
                || Str::contains(
                    Str::lower(trim($group->code.' '.$group->getTranslation('name', 'en').' '.$group->getTranslation('name', 'id'))),
                    ['color', 'colour', 'warna'],
                ))
            ->pluck('id')
            ->all();

        /** @var array<int, string> $optionVariantImages */
        $optionVariantImages = [];
        foreach ($product->variants as $variant) {
            $ownImage = $variant->ownImageUrl();
            if ($ownImage === null) {
                continue;
            }
            foreach ($variant->optionValues as $ov) {
                if (in_array($ov->option_group_id, $colorGroupIds, true) && ! isset($optionVariantImages[$ov->id])) {
                    $optionVariantImages[$ov->id] = $ownImage;
                }
            }
        }

        $variantImageUrl = static function (ProductVariant $variant) use ($optionVariantImages, $colorGroupIds, $product): ?string {
            $ownImage = $variant->ownImageUrl();

            if ($ownImage !== null) {
                return $ownImage;
            }

            foreach ($variant->optionValues as $ov) {
                if (in_array($ov->option_group_id, $colorGroupIds, true) && isset($optionVariantImages[$ov->id])) {
                    return $optionVariantImages[$ov->id];
                }
            }

            return $product->primaryImageUrl();
        };

        $rawProductDesc = (string) $product->getTranslation('description', $lang);

        return Inertia::render('storefront/product', [
            'product' => [
                'id' => $product->id,
                'slug' => $product->slug,
                'name' => (string) $product->getTranslation('name', $lang),
                'description' => $rawProductDesc !== '' ? Str::sanitizeHtml($rawProductDesc) : '',
                'weight' => $product->weight,
                'material' => $materialFacet !== null ? (string) $materialFacet->getTranslation('name', $lang) : null,
                'size_guide' => $sizeGuide,
                'size_guide_html' => $sizeGuide === null && $sizeGuidePage !== null && $sizeGuidePage['body'] !== ''
                    ? Str::sanitizeHtml($sizeGuidePage['body'])
                    : null,
                'wishlisted_variant_ids' => $wishlistedVariantIds,
                'cart_items' => $cartItems,
                'images' => $images,
                'collections' => $product->collections->map(static fn (Collection $c): array => [
                    'slug' => $c->slug,
                    'name' => (string) $c->getTranslation('name', $lang),
                ])->all(),
                'available_promos' => $availablePromos,
                'option_groups' => $product->optionGroups->map(static fn (OptionGroup $group): array => [
                    'id' => $group->id,
                    'code' => $group->code,
                    'name' => (string) $group->getTranslation('name', $lang),
                    'display_type' => $group->display_type ?: 'pill',
                    'values' => $group->values->map(static fn (OptionValue $val): array => [
                        'id' => $val->id,
                        'code' => $val->code,
                        'name' => (string) $val->getTranslation('name', $lang),
                        'color_hex' => $val->resolvedColorHex(),
                        'color_hexes' => $val->resolvedColorHexes(),
                        'swatch_image_url' => $val->resolvedSwatchImageUrl(),
                        'variant_image_url' => $optionVariantImages[$val->id] ?? $val->resolvedSwatchImageUrl() ?? $product->primaryImageUrl(),
                    ])->all(),
                ])->all(),
                'variants' => $product->variants->map(function (ProductVariant $v) use ($lang, $product, $activePromotions, $variantImageUrl): array {
                    $pricing = $this->promotionService->resolveVariantPricing($v, $product, $activePromotions);

                    return [
                        'id' => $v->id,
                        'sku' => $v->sku,
                        'name' => (string) $v->getTranslation('name', $lang),
                        'price' => $pricing['price'],
                        'base_price' => $pricing['base_price'],
                        'compare_at_price' => $pricing['compare_at_price'],
                        'original_price' => $pricing['original_price'],
                        'has_discount' => $pricing['has_discount'],
                        'discount_percent' => $pricing['discount_percent'],
                        'discount_amount' => $pricing['discount_amount'],
                        'promo_label' => $pricing['promo_label'],
                        'is_flash_sale' => $pricing['is_flash_sale'],
                        'flash_sale_badge' => $pricing['flash_sale_badge'],
                        'flash_sale_ends_at' => $pricing['flash_sale_ends_at'],
                        'flash_sale_usage_count' => $pricing['flash_sale_usage_count'],
                        'flash_sale_usage_limit' => $pricing['flash_sale_usage_limit'],
                        'applied_auto_promo' => $pricing['applied_auto_promo'],
                        'stock_on_hand' => $v->stock_on_hand,
                        'low_stock_threshold' => $v->low_stock_threshold,
                        'is_low_stock' => $v->isLowStock(),
                        'track_inventory' => $v->track_inventory,
                        'in_stock' => $v->hasStockFor(1),
                        'weight' => $v->effectiveWeight(),
                        'image_url' => $variantImageUrl($v),
                        'option_value_ids' => $v->optionValues->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all(),
                    ];
                })->all(),
                'reviews' => $this->productReviewService
                    ->approvedReviewsForProduct($product->id)
                    ->map(fn (ProductReview $r): array => $this->productReviewService->formatReview($r))
                    ->all(),
                'review_summary' => $this->productReviewService->reviewSummaryForProduct($product->id),
                'review_context' => $this->productReviewService->reviewContextForUser($user, $product->id),
            ],
            'relatedProducts' => $relatedProducts,
        ]);
    }

    /**
     * Resolve up to 10 related products ranked by shared collections & facet values
     * (mirroring the previous Karima storefront recommendation algorithm), with fallback to latest catalog items.
     *
     * @param  EloquentCollection<int, Promotion>  $activePromotions
     * @return array<int, array<string, mixed>>
     */
    private function resolveRelatedProducts(
        Product $product,
        string $lang,
        EloquentCollection $activePromotions,
        int $limit = 10,
    ): array {
        $collectionIds = array_map('intval', $product->collections->pluck('id')->all());
        $facetIds = array_map('intval', $product->facetValues->pluck('id')->all());

        $baseWith = [
            'featuredAsset',
            'assets',
            'collections',
            'facetValues',
            'optionGroups.values.colorSwatch',
            'variants' => static fn ($q) => $q->where('is_enabled', true)->with('facetValues')->orderBy('price'),
        ];

        $candidates = collect();

        if ($collectionIds !== [] || $facetIds !== []) {
            $candidates = Product::query()
                ->with($baseWith)
                ->where('is_enabled', true)
                ->where('id', '!=', $product->id)
                ->where(static function ($q) use ($collectionIds, $facetIds): void {
                    if ($collectionIds !== []) {
                        $q->orWhereHas('collections', static fn ($cq) => $cq->whereIn('collections.id', $collectionIds));
                    }
                    if ($facetIds !== []) {
                        $q->orWhereHas('facetValues', static fn ($fq) => $fq->whereIn('facet_values.id', $facetIds));
                    }
                })
                ->limit(36)
                ->get();
        }

        // Fallback to featured/latest catalog items if fewer than $limit related matches exist
        if ($candidates->count() < $limit) {
            $excludeIds = array_merge([$product->id], $candidates->pluck('id')->map(static fn ($id): int => (int) $id)->all());
            $fallback = Product::query()
                ->with($baseWith)
                ->where('is_enabled', true)
                ->whereNotIn('id', $excludeIds)
                ->orderByDesc('is_featured')
                ->latest('id')
                ->limit($limit - $candidates->count())
                ->get();

            $candidates = $candidates->concat($fallback);
        }

        $scored = $candidates->map(static function (Product $candidate) use ($collectionIds, $facetIds): array {
            $candCollectionIds = array_map('intval', $candidate->collections->pluck('id')->all());
            $candFacetIds = array_map('intval', $candidate->facetValues->pluck('id')->all());

            $sharedCollections = $collectionIds !== [] ? count(array_intersect($collectionIds, $candCollectionIds)) : 0;
            $sharedFacets = $facetIds !== [] ? count(array_intersect($facetIds, $candFacetIds)) : 0;
            $inStockBonus = $candidate->variants->contains(static fn (ProductVariant $v): bool => $v->hasStockFor(1)) ? 0.1 : 0.0;

            return [
                'product' => $candidate,
                'score' => ($sharedFacets * 1.0) + ($sharedCollections * 0.5) + $inStockBonus,
            ];
        });

        return $scored
            ->sortByDesc(static fn (array $entry): array => [$entry['score'], $entry['product']->id])
            ->take($limit)
            ->map(static fn (array $entry): array => HomeController::formatProductCard($entry['product'], $lang, $activePromotions))
            ->values()
            ->all();
    }

    public function search(Request $request, string $lang): Response
    {
        $queryStr = trim((string) $request->query('q', ''));
        $products = [];

        if ($queryStr !== '') {
            $activePromotions = $this->promotionService->activeCatalogPromotions();
            $like = '%'.mb_strtolower($queryStr).'%';

            $products = Product::query()
                ->with([
                    'featuredAsset',
                    'collections',
                    'facetValues',
                    'variants' => static fn ($q) => $q->where('is_enabled', true)->with('facetValues')->orderBy('price'),
                ])
                ->where('is_enabled', true)
                ->where(static function ($q) use ($like): void {
                    $q->whereRaw('LOWER(slug) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(CAST(name AS CHAR)) LIKE ?', [$like])
                        ->orWhereHas('variants', static fn ($vq) => $vq->whereRaw('LOWER(sku) LIKE ?', [$like]));
                })
                ->limit(36)
                ->get()
                ->map(static fn (Product $product): array => HomeController::formatProductCard($product, $lang, $activePromotions))
                ->all();
        }

        return Inertia::render('storefront/search', [
            'query' => $queryStr,
            'products' => $products,
        ]);
    }
}
