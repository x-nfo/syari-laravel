<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\FeaturedCollection;
use App\Models\HeroBanner;
use App\Models\PopupBanner;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PromoBanner;
use App\Models\Promotion;
use App\Models\SiteSetting;
use App\Services\CollectionFilterService;
use App\Services\PromotionService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class HomeController extends Controller
{
    public function __construct(
        private readonly PromotionService $promotionService,
        private readonly CollectionFilterService $collectionFilterService,
    ) {}

    public function index(string $lang): Response
    {
        $now = now();
        $activePromotions = $this->promotionService->activeCatalogPromotions();

        $heroBanners = HeroBanner::query()
            ->with(['imageAsset', 'mobileImageAsset', 'videoAsset', 'mobileVideoAsset'])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(static fn (HeroBanner $banner): array => [
                'id' => $banner->id,
                'image_url' => $banner->desktopImageUrl() ?? '',
                'mobile_image_url' => $banner->mobileImageUrl() ?? '',
                'video_url' => $banner->desktopVideoUrl() ?? '',
                'mobile_video_url' => $banner->mobileVideoUrl() ?? '',
                'headline' => $banner->headline,
                'subtitle' => $banner->subtitle,
                'cta_text' => $banner->cta_text,
                'cta_link' => $banner->cta_link,
            ])
            ->all();

        $promoBanners = PromoBanner::query()
            ->with('imageAsset')
            ->where('is_active', true)
            ->where(static fn ($q) => $q->whereNull('start_date')->orWhere('start_date', '<=', $now))
            ->where(static fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $now))
            ->orderBy('sort_order')
            ->get()
            ->map(static fn (PromoBanner $banner): array => [
                'id' => $banner->id,
                'image_url' => $banner->resolvedImageUrl() ?? '',
                'title' => $banner->title,
                'description' => $banner->description,
                'link_url' => $banner->link_url,
            ])
            ->all();

        $popup = PopupBanner::activeForPage(isHomePage: true);

        $featuredCollections = FeaturedCollection::query()
            ->with('collection.featuredAsset')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->filter(static fn (FeaturedCollection $fc): bool => $fc->collection !== null && $fc->collection->is_active)
            ->map(static fn (FeaturedCollection $fc): array => [
                'id' => $fc->collection?->id,
                'slug' => $fc->collection?->slug,
                'name' => (string) $fc->collection?->getTranslation('name', $lang),
                'image_url' => $fc->collection?->imageUrl(),
            ])
            ->values()
            ->all();

        $featuredProducts = Product::query()
            ->with([
                'featuredAsset',
                'assets',
                'collections',
                'facetValues',
                'optionGroups.values.colorSwatch',
                'variants' => static fn ($q) => $q->where('is_enabled', true)->with('facetValues')->orderBy('price'),
            ])
            ->where('is_enabled', true)
            ->orderByDesc('is_featured')
            ->latest()
            ->limit(8)
            ->get()
            ->map(static fn (Product $product): array => self::formatProductCard($product, $lang, $activePromotions))
            ->all();

        $primaryFlashSale = $this->promotionService->activeFlashSales($activePromotions)->first();
        $flashSalePayload = $primaryFlashSale !== null
            ? $this->formatFlashSaleSession($primaryFlashSale, $lang, $activePromotions, 8)
            : null;

        $nextUpcoming = $flashSalePayload === null
            ? $this->promotionService->upcomingFlashSales()->first()
            : null;

        $latestArticles = Article::query()
            ->with('featuredImageAsset')
            ->where('is_published', true)
            ->orderByDesc('published_at')
            ->latest()
            ->limit(3)
            ->get()
            ->map(static fn (Article $article): array => [
                'id' => $article->id,
                'slug' => $article->slug,
                'title' => $article->title,
                'excerpt' => $article->excerpt,
                'featured_image' => $article->featuredImageUrl(),
                'published_at' => $article->published_at?->format('d M Y'),
            ])
            ->all();

        return Inertia::render('storefront/home', [
            'heroBanners' => $heroBanners,
            'promoBanners' => $promoBanners,
            'popupBanner' => $popup?->toStorefrontPayload(),
            'flashSale' => $flashSalePayload,
            'upcomingFlashSale' => $nextUpcoming !== null ? [
                'id' => $nextUpcoming->id,
                'name' => $nextUpcoming->name,
                'badge' => $nextUpcoming->flashSaleLabel(),
                'description' => $nextUpcoming->description,
                'formatted_value' => $nextUpcoming->formattedValue(),
                'starts_at' => $nextUpcoming->starts_at?->toIso8601String(),
                'ends_at' => $nextUpcoming->ends_at?->toIso8601String(),
            ] : null,
            'featuredCollections' => $featuredCollections,
            'featuredProducts' => $featuredProducts,
            'latestArticles' => $latestArticles,
        ]);
    }

    public function flashSale(string $lang): Response
    {
        $activePromotions = $this->promotionService->activeCatalogPromotions();
        $activeSessions = $this->promotionService->activeFlashSales($activePromotions)
            ->map(fn (Promotion $promo): array => $this->formatFlashSaleSession($promo, $lang, $activePromotions, 24))
            ->values()
            ->all();

        $upcomingSessions = $this->promotionService->upcomingFlashSales()
            ->map(static fn (Promotion $promo): array => [
                'id' => $promo->id,
                'name' => $promo->name,
                'badge' => $promo->flashSaleLabel(),
                'description' => $promo->description,
                'formatted_value' => $promo->formattedValue(),
                'starts_at' => $promo->starts_at?->toIso8601String(),
                'ends_at' => $promo->ends_at?->toIso8601String(),
                'usage_limit' => $promo->usage_limit,
            ])
            ->values()
            ->all();

        return Inertia::render('storefront/flash-sale', [
            'activeSessions' => $activeSessions,
            'upcomingSessions' => $upcomingSessions,
        ]);
    }

    /**
     * @param  EloquentCollection<int, Promotion>  $activePromotions
     * @return array<string, mixed>
     */
    private function formatFlashSaleSession(
        Promotion $promotion,
        string $lang,
        EloquentCollection $activePromotions,
        int $productLimit = 8,
    ): array {
        $products = $this->promotionService->productsForFlashSale($promotion, $productLimit)
            ->map(static fn (Product $product): array => self::formatProductCard($product, $lang, $activePromotions))
            ->all();

        return [
            'id' => $promotion->id,
            'name' => $promotion->name,
            'badge' => $promotion->flashSaleLabel(),
            'description' => $promotion->description,
            'formatted_value' => $promotion->formattedValue(),
            'starts_at' => $promotion->starts_at?->toIso8601String(),
            'ends_at' => $promotion->ends_at?->toIso8601String(),
            'usage_count' => $promotion->usage_count,
            'usage_limit' => $promotion->usage_limit,
            'remaining_quota' => $promotion->remainingQuota(),
            'products' => $products,
        ];
    }

    public function highlights(Request $request, string $lang): Response
    {
        $activePromotions = $this->promotionService->activeCatalogPromotions();

        $query = Product::query()
            ->where('is_enabled', true)
            ->where('is_featured', true);

        $resolved = $this->collectionFilterService->resolve($query, $request, $lang, $activePromotions);

        return Inertia::render('storefront/collection', [
            'collection' => [
                'slug' => 'highlights',
                'name' => $lang === 'en' ? 'Highlights' : 'Produk Pilihan',
                'description' => $lang === 'en' ? 'Curated modest essentials from Karima Syari.' : 'Pilihan koleksi unggulan Karima Syari.',
            ],
            'baseUrl' => "/{$lang}/highlights",
            'products' => $resolved['products'],
            'totalProducts' => $resolved['totalProducts'],
            'sort' => $resolved['sort'],
            'filters' => $resolved['filters'],
            'filterOptions' => $resolved['filterOptions'],
        ]);
    }

    public function underConstruction(Request $request): SymfonyResponse
    {
        $settings = SiteSetting::current();
        $locale = app()->getLocale();

        // Inertia XHR: force a full-page visit so the 503 document renders without Inertia's error modal.
        if ($request->header('X-Inertia')) {
            return Inertia::location(route('storefront.under-construction', ['lang' => $locale]));
        }

        $response = Inertia::render('storefront/under-construction', [
            'locale' => $locale,
            'storeName' => $settings->store_name ?: 'Karima Syari',
            'logoUrl' => $settings->logoUrl(),
            'maintenanceTitle' => $settings->maintenanceTitle($locale),
            'maintenanceMessage' => $settings->maintenanceMessage($locale),
            'countdownDate' => $settings->countdown_date?->toIso8601String(),
            'whatsappUrl' => $settings->whatsappUrl(),
            'instagramUrl' => $settings->instagram_url,
            'tiktokUrl' => $settings->tiktok_url,
            'csHours' => $settings->cs_hours,
        ])->toResponse($request);

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        if ($settings->under_construction) {
            $response->setStatusCode(SymfonyResponse::HTTP_SERVICE_UNAVAILABLE);
            $response->headers->set('Retry-After', (string) $settings->retryAfterSeconds());
        }

        return $response;
    }

    /**
     * @param  EloquentCollection<int, Promotion>|null  $activePromotions
     * @return array<string, mixed>
     */
    public static function formatProductCard(
        Product $product,
        string $lang,
        ?EloquentCollection $activePromotions = null,
    ): array {
        $promotionService = app(PromotionService::class);
        $bestVariant = null;
        $bestPricing = null;

        /** @var ProductVariant $variant */
        foreach ($product->variants as $variant) {
            $pricing = $promotionService->resolveVariantPricing($variant, $product, $activePromotions);
            if ($bestPricing === null || $pricing['price'] < $bestPricing['price']) {
                $bestVariant = $variant;
                $bestPricing = $pricing;
            }
        }

        $primaryImage = $product->primaryImageUrl();
        $gallery = $product->relationLoaded('assets') ? $product->galleryUrls() : [];
        $secondaryImage = null;
        foreach ($gallery as $url) {
            if ($url !== $primaryImage) {
                $secondaryImage = $url;
                break;
            }
        }

        $firstCollection = $product->relationLoaded('collections') ? $product->collections->first() : null;
        $categoryName = $firstCollection !== null ? (string) $firstCollection->getTranslation('name', $lang) : null;

        /** @var array<int, string> $colorSwatches */
        $colorSwatches = [];
        if ($product->relationLoaded('optionGroups')) {
            foreach ($product->optionGroups as $group) {
                if (! in_array($group->display_type, ['color_swatch', 'variant_image'], true)) {
                    continue;
                }
                foreach ($group->values as $val) {
                    $hex = $val->resolvedColorHex();
                    if ($hex !== null && ! in_array($hex, $colorSwatches, true)) {
                        $colorSwatches[] = $hex;
                    }
                    if (count($colorSwatches) >= 6) {
                        break 2;
                    }
                }
            }
        }

        return [
            'id' => $product->id,
            'slug' => $product->slug,
            'name' => (string) $product->getTranslation('name', $lang),
            'category' => $categoryName,
            'price' => $bestPricing['price'] ?? 0,
            'base_price' => $bestPricing['base_price'] ?? 0,
            'compare_at_price' => $bestPricing['compare_at_price'] ?? null,
            'original_price' => $bestPricing['original_price'] ?? null,
            'has_discount' => $bestPricing['has_discount'] ?? false,
            'discount_percent' => $bestPricing['discount_percent'] ?? null,
            'promo_label' => $bestPricing['promo_label'] ?? null,
            'promo_badge' => $bestPricing['promo_badge'] ?? null,
            'is_flash_sale' => $bestPricing['is_flash_sale'] ?? false,
            'flash_sale_badge' => $bestPricing['flash_sale_badge'] ?? null,
            'flash_sale_ends_at' => $bestPricing['flash_sale_ends_at'] ?? null,
            'flash_sale_usage_count' => $bestPricing['flash_sale_usage_count'] ?? null,
            'flash_sale_usage_limit' => $bestPricing['flash_sale_usage_limit'] ?? null,
            'in_stock' => $product->variants->contains(static fn ($v): bool => $v->hasStockFor(1)),
            'image_url' => $primaryImage,
            'secondary_image_url' => $secondaryImage,
            'colors' => $colorSwatches,
            'default_variant_id' => $bestVariant?->id,
        ];
    }
}
