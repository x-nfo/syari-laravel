<?php

namespace App\Services;

use App\Enums\PromotionType;
use App\Models\Cart;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use DomainException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Cache;

class PromotionService
{
    private const string ACTIVE_CATALOG_CACHE_KEY = 'promotions:active_catalog:v2';

    private const int ACTIVE_CATALOG_CACHE_TTL_SECONDS = 60;

    /**
     * Fetch all currently valid active promotions for catalog pricing and promo badges.
     *
     * @return EloquentCollection<int, Promotion>
     */
    public function activeCatalogPromotions(): EloquentCollection
    {
        $cachedRows = Cache::get(self::ACTIVE_CATALOG_CACHE_KEY);

        if (! is_array($cachedRows)) {
            $rows = Promotion::query()
                ->where('is_active', true)
                ->orderByDesc('id')
                ->get();

            $cachedRows = $rows
                ->map(static fn (Promotion $promo): array => $promo->getAttributes())
                ->values()
                ->all();

            Cache::put(
                self::ACTIVE_CATALOG_CACHE_KEY,
                $cachedRows,
                self::ACTIVE_CATALOG_CACHE_TTL_SECONDS,
            );

            /** @var EloquentCollection<int, Promotion> $valid */
            $valid = $rows
                ->filter(static fn (Promotion $promo): bool => $promo->isCurrentlyValid())
                ->values();

            return $valid;
        }

        $hydrated = new EloquentCollection;

        foreach ($cachedRows as $attributes) {
            if (! is_array($attributes)) {
                continue;
            }

            $promotion = new Promotion;
            $promotion->setRawAttributes($attributes, true);
            $promotion->exists = true;

            if ($promotion->isCurrentlyValid()) {
                $hydrated->push($promotion);
            }
        }

        return $hydrated;
    }

    /**
     * Fetch all active Flash Sale promotions ordered by earliest ending time first.
     *
     * @param  EloquentCollection<int, Promotion>|null  $activePromotions
     * @return EloquentCollection<int, Promotion>
     */
    public function activeFlashSales(?EloquentCollection $activePromotions = null): EloquentCollection
    {
        $source = $activePromotions ?? $this->activeCatalogPromotions();

        /** @var EloquentCollection<int, Promotion> $flashSales */
        $flashSales = $source
            ->filter(static fn (Promotion $promo): bool => $promo->isActiveFlashSale())
            ->sortBy(static fn (Promotion $promo): int => $promo->ends_at?->getTimestamp() ?? PHP_INT_MAX)
            ->values();

        return $flashSales;
    }

    /**
     * Fetch upcoming scheduled Flash Sale promotions ordered by earliest start time.
     *
     * @return EloquentCollection<int, Promotion>
     */
    public function upcomingFlashSales(): EloquentCollection
    {
        /** @var EloquentCollection<int, Promotion> $upcoming */
        $upcoming = Promotion::query()
            ->where('is_flash_sale', true)
            ->where('is_active', true)
            ->whereNull('code')
            ->whereNotNull('starts_at')
            ->where('starts_at', '>', now())
            ->orderBy('starts_at')
            ->get()
            ->filter(static fn (Promotion $promo): bool => $promo->isUpcomingFlashSale())
            ->values();

        return $upcoming;
    }

    /**
     * Query enabled products targeted by a Flash Sale promotion.
     *
     * @return EloquentCollection<int, Product>
     */
    public function productsForFlashSale(Promotion $promotion, int $limit = 12): EloquentCollection
    {
        $query = Product::query()
            ->with([
                'featuredAsset',
                'imageAsset',
                'assets',
                'collections',
                'optionGroups.values.colorSwatch',
                'variants' => static fn ($q) => $q->where('is_enabled', true)->orderBy('price'),
            ])
            ->where('is_enabled', true);

        if ($promotion->type->targetsProducts()) {
            $productIds = array_map('intval', $promotion->target_product_ids ?? []);
            $collectionIds = array_map('intval', $promotion->target_collection_ids ?? []);
            $variantIds = array_map('intval', $promotion->target_variant_ids ?? []);
            if ($productIds === [] && $collectionIds === [] && $variantIds === []) {
                return new EloquentCollection;
            }

            $query->where(static function ($q) use ($productIds, $collectionIds, $variantIds): void {
                if ($productIds !== []) {
                    $q->orWhereIn('products.id', $productIds);
                }
                if ($collectionIds !== []) {
                    $q->orWhereHas('collections', static fn ($cq) => $cq->whereIn('collections.id', $collectionIds));
                }
                if ($variantIds !== []) {
                    $q->orWhereHas('variants', static fn ($vq) => $vq->where('is_enabled', true)->whereIn('product_variants.id', $variantIds));
                }
            });
        }

        if ($promotion->exclude_sale_items) {
            $query->whereHas('variants', static function ($vq): void {
                $vq->where('is_enabled', true)
                    ->where(static fn ($sub) => $sub->whereNull('compare_at_price')->orWhereColumn('compare_at_price', '<=', 'price'));
            });
        }

        /** @var EloquentCollection<int, Product> $products */
        $products = $query
            ->orderByDesc('is_featured')
            ->latest('products.id')
            ->limit($limit)
            ->get();

        return $products;
    }

    /**
     * Resolve effective display price, strikethrough original price, discount percent,
     * and automatic/targeted promo metadata for a single product variant.
     *
     * @param  EloquentCollection<int, Promotion>|null  $activePromotions
     * @return array{
     *     price: int,
     *     base_price: int,
     *     compare_at_price: int|null,
     *     original_price: int|null,
     *     has_discount: bool,
     *     discount_percent: int|null,
     *     discount_amount: int,
     *     promo_label: string|null,
     *     promo_badge: string|null,
     *     is_flash_sale: bool,
     *     flash_sale_badge: string|null,
     *     flash_sale_ends_at: string|null,
     *     flash_sale_usage_count: int|null,
     *     flash_sale_usage_limit: int|null,
     *     applied_auto_promo: array{id: int, name: string, formatted_value: string, min_order_amount: int, ends_at: string|null, is_flash_sale: bool, flash_sale_badge: string|null, usage_count: int, usage_limit: int|null}|null
     * }
     */
    public function resolveVariantPricing(
        ProductVariant $variant,
        ?Product $product = null,
        ?EloquentCollection $activePromotions = null,
    ): array {
        $resolvedProduct = $product ?? $variant->product;
        $promotions = $activePromotions ?? $this->activeCatalogPromotions();

        $basePrice = max(0, $variant->price);
        $compareAtPrice = ($variant->compare_at_price !== null && $variant->compare_at_price > $basePrice)
            ? $variant->compare_at_price
            : null;

        $bestAutoDiscount = 0;
        $bestAutoPromo = null;
        $fallbackBadgePromo = null;

        foreach ($promotions as $promo) {
            if (! $promo->isCurrentlyValid()) {
                continue;
            }

            if ($promo->exclude_sale_items && $compareAtPrice !== null) {
                continue;
            }

            if ($promo->type->targetsProducts()) {
                if (! $this->promotionMatchesVariant($promo, $variant, $resolvedProduct)) {
                    continue;
                }

                if ($promo->isAutomatic() && $basePrice >= $promo->min_order_amount) {
                    $discount = $this->calculateUnitDiscount($promo, $basePrice);
                    if ($discount > $bestAutoDiscount) {
                        $bestAutoDiscount = $discount;
                        $bestAutoPromo = $promo;
                    }
                } elseif ($fallbackBadgePromo === null) {
                    $fallbackBadgePromo = $promo;
                }

                continue;
            }

            if (
                $promo->type === PromotionType::PercentageOrder
                && $promo->isAutomatic()
            ) {
                if ($basePrice >= $promo->min_order_amount) {
                    $discount = $this->calculateUnitDiscount($promo, $basePrice);
                    if ($discount > $bestAutoDiscount) {
                        $bestAutoDiscount = $discount;
                        $bestAutoPromo = $promo;
                    }
                } elseif ($fallbackBadgePromo === null) {
                    $fallbackBadgePromo = $promo;
                }
            }
        }

        $finalPrice = max(0, $basePrice - $bestAutoDiscount);
        $originalPrice = null;

        if ($bestAutoDiscount > 0) {
            $originalPrice = $compareAtPrice ?? $basePrice;
        } elseif ($compareAtPrice !== null) {
            $originalPrice = $compareAtPrice;
        }

        $hasDiscount = $originalPrice !== null && $originalPrice > $finalPrice;
        $discountAmount = $hasDiscount ? ($originalPrice - $finalPrice) : 0;
        $discountPercent = $hasDiscount
            ? max(1, (int) round(($discountAmount / $originalPrice) * 100))
            : null;

        $promoLabel = $bestAutoPromo?->name;
        $promoBadge = null;

        if ($bestAutoPromo !== null) {
            $promoBadge = $bestAutoPromo->name;
        } elseif ($fallbackBadgePromo !== null) {
            $promoBadge = $fallbackBadgePromo->code !== null
                ? "{$fallbackBadgePromo->code} • {$fallbackBadgePromo->formattedValue()}"
                : "{$fallbackBadgePromo->name} ({$fallbackBadgePromo->formattedValue()})";
        }

        $isFlashSale = $bestAutoPromo !== null && $bestAutoPromo->isActiveFlashSale();

        return [
            'price' => $finalPrice,
            'base_price' => $basePrice,
            'compare_at_price' => $compareAtPrice,
            'original_price' => $hasDiscount ? $originalPrice : null,
            'has_discount' => $hasDiscount,
            'discount_percent' => $discountPercent,
            'discount_amount' => $discountAmount,
            'promo_label' => $promoLabel,
            'promo_badge' => $promoBadge,
            'is_flash_sale' => $isFlashSale,
            'flash_sale_badge' => $isFlashSale ? $bestAutoPromo->flashSaleLabel() : null,
            'flash_sale_ends_at' => $isFlashSale ? $bestAutoPromo->ends_at?->toIso8601String() : null,
            'flash_sale_usage_count' => $isFlashSale ? $bestAutoPromo->usage_count : null,
            'flash_sale_usage_limit' => $isFlashSale ? $bestAutoPromo->usage_limit : null,
            'applied_auto_promo' => $bestAutoPromo !== null ? [
                'id' => $bestAutoPromo->id,
                'name' => $bestAutoPromo->name,
                'formatted_value' => $bestAutoPromo->formattedValue(),
                'min_order_amount' => $bestAutoPromo->min_order_amount,
                'ends_at' => $bestAutoPromo->ends_at?->toIso8601String(),
                'is_flash_sale' => $isFlashSale,
                'flash_sale_badge' => $isFlashSale ? $bestAutoPromo->flashSaleLabel() : null,
                'usage_count' => $bestAutoPromo->usage_count,
                'usage_limit' => $bestAutoPromo->usage_limit,
            ] : null,
        ];
    }

    /**
     * List active promotions applicable to a product for display on the Product Detail Page.
     * Includes automatic promos (product-targeted or store-wide) and product/collection-targeted coupon promos.
     *
     * @param  EloquentCollection<int, Promotion>|null  $activePromotions
     * @return array<int, array{
     *     id: int,
     *     name: string,
     *     description: string|null,
     *     code: string|null,
     *     is_automatic: bool,
     *     type: string,
     *     formatted_value: string,
     *     min_order_amount: int,
     *     ends_at: string|null
     * }>
     */
    public function availablePromotionsForProduct(
        Product $product,
        ?EloquentCollection $activePromotions = null,
    ): array {
        $promotions = $activePromotions ?? $this->activeCatalogPromotions();
        $variants = $product->variants;
        $eligible = [];

        foreach ($promotions as $promo) {
            if (! $promo->isCurrentlyValid()) {
                continue;
            }

            if (
                $promo->exclude_sale_items
                && $variants->isNotEmpty()
                && $variants->every(static fn (ProductVariant $v): bool => $v->compare_at_price !== null && $v->compare_at_price > $v->price)
            ) {
                continue;
            }

            if ($promo->type->targetsProducts()) {
                $matches = $this->promotionMatchesProduct($promo, $product);

                if (! $matches) {
                    foreach ($variants as $variant) {
                        if ($this->promotionMatchesVariant($promo, $variant, $product)) {
                            $matches = true;
                            break;
                        }
                    }
                }

                if (! $matches) {
                    continue;
                }
            } elseif (! $promo->isAutomatic()) {
                // Keep private store-wide coupon codes hidden from product pages unless targeted
                continue;
            }

            $eligible[] = [
                'id' => $promo->id,
                'name' => $promo->name,
                'description' => $promo->description,
                'code' => $promo->code,
                'is_automatic' => $promo->isAutomatic(),
                'type' => $promo->type->value,
                'formatted_value' => $promo->formattedValue(),
                'min_order_amount' => $promo->min_order_amount,
                'ends_at' => $promo->ends_at?->toIso8601String(),
            ];
        }

        return $eligible;
    }

    private function calculateUnitDiscount(Promotion $promotion, int $unitPrice): int
    {
        if ($unitPrice <= 0) {
            return 0;
        }

        if ($promotion->type === PromotionType::SpecificProductsFixedItem) {
            return min($unitPrice, max(0, $promotion->discount_value));
        }

        if ($promotion->type === PromotionType::SpecificProductsFixedPrice) {
            if ($promotion->discount_value <= 0) {
                return 0;
            }

            return max(0, $unitPrice - $promotion->discount_value);
        }

        if ($promotion->type->isPercentage()) {
            $percent = min(100, max(0, $promotion->discount_value));
            $discount = (int) round($unitPrice * ($percent / 100));

            if ($promotion->max_discount_amount !== null && $promotion->max_discount_amount > 0) {
                $discount = min($discount, $promotion->max_discount_amount);
            }

            return min($unitPrice, max(0, $discount));
        }

        return 0;
    }

    private function promotionMatchesProduct(Promotion $promotion, Product $product): bool
    {
        $targetProductIds = array_map('intval', $promotion->target_product_ids ?? []);
        if ($targetProductIds !== [] && in_array($product->id, $targetProductIds, true)) {
            return true;
        }

        $targetCollectionIds = array_map('intval', $promotion->target_collection_ids ?? []);
        if ($targetCollectionIds !== []) {
            $product->loadMissing('collections');
            $productCollectionIds = array_map('intval', $product->collections->pluck('id')->all());
            if (array_intersect($targetCollectionIds, $productCollectionIds) !== []) {
                return true;
            }
        }

        return false;
    }

    private function promotionMatchesVariant(Promotion $promotion, ProductVariant $variant, ?Product $product = null): bool
    {
        $targetVariantIds = array_map('intval', $promotion->target_variant_ids ?? []);
        if ($targetVariantIds !== [] && in_array($variant->id, $targetVariantIds, true)) {
            return true;
        }

        $resolvedProduct = $product ?? $variant->product;
        if ($resolvedProduct !== null && $this->promotionMatchesProduct($promotion, $resolvedProduct)) {
            return true;
        }

        $targetProductIds = array_map('intval', $promotion->target_product_ids ?? []);
        if ($targetProductIds !== [] && in_array($variant->product_id, $targetProductIds, true)) {
            return true;
        }

        return false;
    }

    public function findValidCoupon(string $code, ?string $customerEmail = null, ?int $userId = null): ?Promotion
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            return null;
        }

        $promotion = Promotion::query()
            ->whereRaw('UPPER(code) = ?', [$normalized])
            ->first();

        if ($promotion === null || ! $promotion->isCurrentlyValid()) {
            return null;
        }

        if ($promotion->hasCustomerReachedLimit($customerEmail, $userId)) {
            return null;
        }

        return $promotion;
    }

    /**
     * Validate a coupon code against a cart and throw an actionable DomainException on failure.
     */
    public function validateCouponForCart(
        Cart $cart,
        string $code,
        int $subtotal,
        ?string $customerEmail = null,
        ?int $userId = null,
    ): Promotion {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            throw new DomainException('Kode kupon tidak boleh kosong.');
        }

        $promotion = Promotion::query()
            ->whereRaw('UPPER(code) = ?', [$normalized])
            ->first();

        if ($promotion === null || ! $promotion->is_active) {
            throw new DomainException('Kode kupon tidak ditemukan atau tidak aktif.');
        }

        if ($promotion->starts_at !== null && $promotion->starts_at->isFuture()) {
            throw new DomainException('Kode kupon belum memasuki periode berlaku.');
        }

        if ($promotion->ends_at !== null && $promotion->ends_at->isBefore(now())) {
            throw new DomainException('Kode kupon sudah kedaluwarsa.');
        }

        if ($promotion->usage_limit !== null && $promotion->usage_count >= $promotion->usage_limit) {
            throw new DomainException('Kuota pemakaian kode kupon ini sudah habis.');
        }

        if ($promotion->hasCustomerReachedLimit($customerEmail, $userId)) {
            throw new DomainException('Anda sudah mencapai batas pemakaian untuk kode kupon ini.');
        }

        if ($subtotal < $promotion->min_order_amount) {
            $minFormatted = 'Rp '.number_format($promotion->min_order_amount, 0, ',', '.');

            throw new DomainException("Minimum belanja untuk kupon ini adalah {$minFormatted}.");
        }

        // Simulate full waterfall stacking against active automatic promotions without mutating $cart->coupon_code
        $bucket = $promotion->type->bucket();
        if ($bucket === 'order' || $bucket === 'shipping' || $promotion->exclude_sale_items) {
            $simulation = $this->calculateForCart(
                cart: $cart,
                subtotal: $subtotal,
                shippingCost: max(0, $cart->shipping_cost),
                customerEmail: $customerEmail,
                userId: $userId,
                explicitCouponOverride: $promotion,
            );

            $appliedEntry = collect($simulation['applied_promotions'])->first(
                static fn (array $entry): bool => $entry['promotion']->id === $promotion->id,
            );

            $isValidApplication = $appliedEntry !== null
                && ($promotion->type->isShipping() || $appliedEntry['discount_amount'] > 0);

            if (! $isValidApplication) {
                $minFormatted = 'Rp '.number_format($promotion->min_order_amount, 0, ',', '.');
                $subtotalAfterProduct = max(0, $subtotal - $simulation['product_discount']);

                if ($simulation['product_discount'] > 0 && $subtotalAfterProduct < $promotion->min_order_amount) {
                    throw new DomainException("Minimum belanja setelah diskon produk untuk kupon ini adalah {$minFormatted}.");
                }

                if ($promotion->exclude_sale_items) {
                    if ($bucket === 'order') {
                        $eligibleNonSale = $this->calculateEligibleNonSaleSubtotal(
                            cart: $cart,
                            subtotal: $subtotalAfterProduct,
                            existingItemDiscounts: $simulation['item_discounts'],
                        );

                        if ($eligibleNonSale > 0 && $eligibleNonSale < $promotion->min_order_amount) {
                            throw new DomainException("Minimum belanja setelah diskon produk untuk kupon ini adalah {$minFormatted}.");
                        }
                    }

                    throw new DomainException('Kupon ini tidak berlaku untuk produk yang sudah berdiskon harga coret.');
                }

                if ($promotion->type->targetsProducts()) {
                    throw new DomainException('Tidak ada produk di keranjang yang memenuhi syarat promo ini.');
                }

                throw new DomainException('Kode kupon tidak berlaku untuk kombinasi promo atau item di keranjang Anda.');
            }
        } elseif ($promotion->type->targetsProducts()) {
            $eval = $this->evaluatePromotion($promotion, $cart, $subtotal, max(0, $cart->shipping_cost));
            if ($eval['discount_total'] <= 0) {
                throw new DomainException('Tidak ada produk di keranjang yang memenuhi syarat promo ini.');
            }
        }

        return $promotion;
    }

    /**
     * Evaluate a single promotion against cart items, subtotal, and shipping cost.
     *
     * @param  array<int, int>  $existingItemDiscounts
     * @return array{discount_total: int, shipping_discount: int, item_discounts: array<int, int>}
     */
    public function evaluatePromotion(
        Promotion $promotion,
        Cart $cart,
        int $subtotal,
        int $shippingCost = 0,
        array $existingItemDiscounts = [],
    ): array {
        if ($subtotal < $promotion->min_order_amount) {
            return ['discount_total' => 0, 'shipping_discount' => 0, 'item_discounts' => []];
        }

        $itemDiscounts = [];
        $productDiscount = 0;
        $shippingDiscount = 0;

        if ($promotion->type === PromotionType::PercentageOrder || $promotion->type === PromotionType::FixedOrder) {
            $eligibleSubtotal = $subtotal;

            if ($promotion->exclude_sale_items) {
                $eligibleSubtotal = $this->calculateEligibleNonSaleSubtotal($cart, $subtotal, $existingItemDiscounts);
                if ($eligibleSubtotal <= 0 || $eligibleSubtotal < $promotion->min_order_amount) {
                    return ['discount_total' => 0, 'shipping_discount' => 0, 'item_discounts' => []];
                }
            }

            if ($promotion->type === PromotionType::PercentageOrder) {
                $percent = min(100, max(0, $promotion->discount_value));
                $productDiscount = (int) round($eligibleSubtotal * ($percent / 100));
                if ($promotion->max_discount_amount !== null && $promotion->max_discount_amount > 0) {
                    $productDiscount = min($productDiscount, $promotion->max_discount_amount);
                }
            } else {
                $productDiscount = min($eligibleSubtotal, max(0, $promotion->discount_value));
            }
        } elseif ($promotion->type->targetsProducts()) {
            $cart->loadMissing('items.variant.product.collections');

            $targetProductIds = array_map('intval', $promotion->target_product_ids ?? []);
            $targetCollectionIds = array_map('intval', $promotion->target_collection_ids ?? []);
            $targetVariantIds = array_map('intval', $promotion->target_variant_ids ?? []);

            $matchedTotal = 0;

            foreach ($cart->items as $item) {
                $variant = $item->variant;
                if ($variant === null) {
                    continue;
                }

                if ($promotion->exclude_sale_items && $this->isSaleVariant($variant)) {
                    continue;
                }

                $matchesVariant = $targetVariantIds !== [] && in_array($variant->id, $targetVariantIds, true);
                $matchesProduct = $targetProductIds !== [] && in_array($variant->product_id, $targetProductIds, true);
                $matchesCollection = false;

                if ($targetCollectionIds !== [] && $variant->product !== null) {
                    $productCollectionIds = array_map('intval', $variant->product->collections->pluck('id')->all());
                    $matchesCollection = array_intersect($targetCollectionIds, $productCollectionIds) !== [];
                }

                if (! ($matchesVariant || $matchesProduct || $matchesCollection)) {
                    continue;
                }

                if ($promotion->type === PromotionType::SpecificProductsFixedItem) {
                    $perItemDiscount = min($variant->price, max(0, $promotion->discount_value));
                    $lineDiscount = $perItemDiscount * $item->quantity;
                } elseif ($promotion->type === PromotionType::SpecificProductsFixedPrice) {
                    $perItemDiscount = $promotion->discount_value > 0
                        ? max(0, $variant->price - $promotion->discount_value)
                        : 0;
                    $lineDiscount = $perItemDiscount * $item->quantity;
                } else {
                    $percent = min(100, max(0, $promotion->discount_value));
                    $lineDiscount = (int) round(($variant->price * $item->quantity) * ($percent / 100));
                }

                if ($lineDiscount <= 0) {
                    continue;
                }

                $itemDiscounts[$item->id] = $lineDiscount;
                $matchedTotal += $lineDiscount;
            }

            $productDiscount = $matchedTotal;

            // Apply max_discount_amount cap proportionally if configured on percentage product promos
            if (
                $promotion->type === PromotionType::SpecificProductsPercentage
                && $promotion->max_discount_amount !== null
                && $promotion->max_discount_amount > 0
                && $productDiscount > $promotion->max_discount_amount
            ) {
                $cap = $promotion->max_discount_amount;
                $ratio = $cap / $productDiscount;
                $allocated = 0;
                $keys = array_keys($itemDiscounts);
                foreach ($keys as $idx => $itemId) {
                    if ($idx === count($keys) - 1) {
                        $itemDiscounts[$itemId] = max(0, $cap - $allocated);
                    } else {
                        $scaled = (int) floor($itemDiscounts[$itemId] * $ratio);
                        $itemDiscounts[$itemId] = $scaled;
                        $allocated += $scaled;
                    }
                }
                $productDiscount = $cap;
            }
        } elseif ($promotion->type === PromotionType::ShippingDiscount) {
            $effectiveShipping = max(0, $shippingCost);
            if ($effectiveShipping > 0) {
                $shippingDiscount = $promotion->discount_value <= 0
                    ? $effectiveShipping
                    : min($effectiveShipping, $promotion->discount_value);
            }
        }

        $cappedProductDiscount = min($subtotal, max(0, $productDiscount));
        $totalDiscount = $cappedProductDiscount + max(0, $shippingDiscount);

        return [
            'discount_total' => $totalDiscount,
            'shipping_discount' => max(0, $shippingDiscount),
            'item_discounts' => $itemDiscounts,
        ];
    }

    /**
     * Evaluate a valid combination of product promotions (max 1 winning promo per cart item)
     * plus optional order and shipping promotions using Waterfall order:
     * 1) Product bucket -> 2) Order bucket (on subtotal after product discount) -> 3) Shipping bucket.
     *
     * @param  Promotion|array<int, Promotion>|null  $productPromo
     * @return array{
     *     promotion: Promotion|null,
     *     applied_promotions: array<int, array{promotion: Promotion, bucket: string, is_automatic: bool, discount_amount: int}>,
     *     product_discount: int,
     *     order_discount: int,
     *     shipping_discount: int,
     *     discount_total: int,
     *     item_discounts: array<int, int>,
     *     is_automatic: bool
     * }
     */
    public function evaluateStackedPromotions(
        Promotion|array|null $productPromo,
        ?Promotion $orderPromo,
        ?Promotion $shippingPromo,
        Cart $cart,
        int $subtotal,
        int $shippingCost = 0,
    ): array {
        $effectiveShipping = max(0, $shippingCost);
        $applied = [];
        $productDiscount = 0;
        $orderDiscount = 0;
        $shippingDiscount = 0;
        $itemDiscounts = [];

        /** @var array<int, Promotion> $productPromos */
        $productPromos = [];
        if ($productPromo instanceof Promotion) {
            if ($subtotal >= $productPromo->min_order_amount) {
                $productPromos[] = $productPromo;
            }
        } elseif (is_array($productPromo)) {
            $seenIds = [];
            foreach ($productPromo as $candidate) {
                if (
                    ! in_array($candidate->id, $seenIds, true)
                    && $subtotal >= $candidate->min_order_amount
                ) {
                    $productPromos[] = $candidate;
                    $seenIds[] = $candidate->id;
                }
            }
        }

        // 1. Product bucket (non-overlapping: at most 1 winning promo per cart item)
        if (count($productPromos) === 1) {
            $singlePromo = $productPromos[0];
            $eval = $this->evaluatePromotion($singlePromo, $cart, $subtotal, 0);
            if ($eval['discount_total'] > 0) {
                $productDiscount = min($subtotal, $eval['discount_total']);
                $itemDiscounts = $eval['item_discounts'];
                $applied[] = [
                    'promotion' => $singlePromo,
                    'bucket' => 'product',
                    'is_automatic' => $singlePromo->isAutomatic(),
                    'discount_amount' => $productDiscount,
                ];
            }
        } elseif (count($productPromos) > 1) {
            /** @var array<int, array{promotion: Promotion, item_id: int, discount: int, is_explicit: bool}> $bestPerItem */
            $bestPerItem = [];

            foreach ($productPromos as $candidate) {
                $eval = $this->evaluatePromotion($candidate, $cart, $subtotal, 0);
                $isExplicit = ! $candidate->isAutomatic();

                foreach ($eval['item_discounts'] as $itemId => $lineDiscount) {
                    if ($lineDiscount <= 0) {
                        continue;
                    }

                    $current = $bestPerItem[$itemId] ?? null;
                    $shouldReplace = false;

                    if ($current === null) {
                        $shouldReplace = true;
                    } elseif ($isExplicit && ! $current['is_explicit']) {
                        $shouldReplace = true;
                    } elseif ($isExplicit === $current['is_explicit'] && $lineDiscount > $current['discount']) {
                        $shouldReplace = true;
                    }

                    if ($shouldReplace) {
                        $bestPerItem[$itemId] = [
                            'promotion' => $candidate,
                            'item_id' => $itemId,
                            'discount' => $lineDiscount,
                            'is_explicit' => $isExplicit,
                        ];
                    }
                }
            }

            /** @var array<int, array{promotion: Promotion, total: int}> $totalsByPromoId */
            $totalsByPromoId = [];
            foreach ($bestPerItem as $itemId => $winner) {
                $itemDiscounts[$itemId] = $winner['discount'];
                $promoId = $winner['promotion']->id;

                if (! isset($totalsByPromoId[$promoId])) {
                    $totalsByPromoId[$promoId] = [
                        'promotion' => $winner['promotion'],
                        'total' => 0,
                    ];
                }

                $totalsByPromoId[$promoId]['total'] += $winner['discount'];
            }

            $productDiscount = min($subtotal, max(0, array_sum($itemDiscounts)));

            foreach ($totalsByPromoId as $entry) {
                if ($entry['total'] > 0) {
                    $applied[] = [
                        'promotion' => $entry['promotion'],
                        'bucket' => 'product',
                        'is_automatic' => $entry['promotion']->isAutomatic(),
                        'discount_amount' => min($subtotal, $entry['total']),
                    ];
                }
            }
        }

        $subtotalAfterProduct = max(0, $subtotal - $productDiscount);

        // 2. Order bucket (waterfall on subtotal after product discount)
        if ($orderPromo !== null && $subtotalAfterProduct >= $orderPromo->min_order_amount) {
            $eval = $this->evaluatePromotion($orderPromo, $cart, $subtotalAfterProduct, 0, $itemDiscounts);
            if ($eval['discount_total'] > 0) {
                $orderDiscount = min($subtotalAfterProduct, $eval['discount_total']);
                $applied[] = [
                    'promotion' => $orderPromo,
                    'bucket' => 'order',
                    'is_automatic' => $orderPromo->isAutomatic(),
                    'discount_amount' => $orderDiscount,
                ];
            }
        }

        // 3. Shipping bucket
        if ($shippingPromo !== null && $subtotalAfterProduct >= $shippingPromo->min_order_amount) {
            $eval = $this->evaluatePromotion($shippingPromo, $cart, $subtotalAfterProduct, $effectiveShipping);
            $shippingDiscount = $eval['shipping_discount'];

            // Surface eligible shipping promo even before courier is chosen (shippingCost === 0)
            if ($shippingDiscount > 0 || $effectiveShipping === 0) {
                $applied[] = [
                    'promotion' => $shippingPromo,
                    'bucket' => 'shipping',
                    'is_automatic' => $shippingPromo->isAutomatic(),
                    'discount_amount' => $shippingDiscount,
                ];
            }
        }

        $totalDiscount = $productDiscount + $orderDiscount + $shippingDiscount;
        $primary = $this->resolvePrimaryAppliedPromotion($applied);

        return [
            'promotion' => $primary['promotion'] ?? null,
            'applied_promotions' => $applied,
            'product_discount' => $productDiscount,
            'order_discount' => $orderDiscount,
            'shipping_discount' => $shippingDiscount,
            'discount_total' => $totalDiscount,
            'item_discounts' => $itemDiscounts,
            'is_automatic' => $primary !== null ? $primary['is_automatic'] : false,
        ];
    }

    /**
     * Calculate discount total and per-cart-item discount breakdown in IDR using Controlled Bucket Stacking.
     * Supports combining up to 1 Product + 1 Order + 1 Shipping promotion when mutually stackable.
     *
     * @return array{
     *     promotion: Promotion|null,
     *     applied_promotions: array<int, array{promotion: Promotion, bucket: string, is_automatic: bool, discount_amount: int}>,
     *     product_discount: int,
     *     order_discount: int,
     *     shipping_discount: int,
     *     discount_total: int,
     *     item_discounts: array<int, int>,
     *     is_automatic: bool
     * }
     */
    public function calculateForCart(
        Cart $cart,
        int $subtotal,
        ?int $shippingCost = null,
        ?string $customerEmail = null,
        ?int $userId = null,
        ?Promotion $explicitCouponOverride = null,
    ): array {
        $effectiveShipping = $shippingCost ?? max(0, $cart->shipping_cost);

        $automaticPromotions = Promotion::query()
            ->whereNull('code')
            ->where('is_active', true)
            ->orderByDesc('id')
            ->get()
            ->filter(static fn (Promotion $promo): bool => $promo->isCurrentlyValid()
                && ! $promo->hasCustomerReachedLimit($customerEmail, $userId)
                && $subtotal >= $promo->min_order_amount)
            ->values();

        /** @var array<int, Promotion> $autoProducts */
        $autoProducts = [];
        /** @var array<int, Promotion> $autoOrders */
        $autoOrders = [];
        /** @var array<int, Promotion> $autoShippings */
        $autoShippings = [];

        foreach ($automaticPromotions as $autoPromo) {
            match ($autoPromo->type->bucket()) {
                'product' => $autoProducts[] = $autoPromo,
                'shipping' => $autoShippings[] = $autoPromo,
                default => $autoOrders[] = $autoPromo,
            };
        }

        /** @var array<string, Promotion> $explicitByBucket */
        $explicitByBucket = [];

        if ($explicitCouponOverride !== null) {
            if ($subtotal >= $explicitCouponOverride->min_order_amount) {
                $explicitByBucket[$explicitCouponOverride->type->bucket()] = $explicitCouponOverride;
            }
        }

        foreach ($cart->normalizedCouponCodes() as $couponCode) {
            $candidateCoupon = $this->findValidCoupon($couponCode, $customerEmail, $userId);
            if ($candidateCoupon === null || $subtotal < $candidateCoupon->min_order_amount) {
                continue;
            }

            $bucket = $candidateCoupon->type->bucket();
            if (array_key_exists($bucket, $explicitByBucket)) {
                continue;
            }

            $canCombineWithAll = true;
            foreach ($explicitByBucket as $existingExplicit) {
                if (! $existingExplicit->canCombineWith($candidateCoupon)) {
                    $canCombineWithAll = false;
                    break;
                }
            }

            if ($canCombineWithAll) {
                $explicitByBucket[$bucket] = $candidateCoupon;
            }
        }

        $explicitList = array_values($explicitByBucket);
        $allowsAllExplicit = static function (Promotion $candidate) use ($explicitList): bool {
            foreach ($explicitList as $explicitPromo) {
                if (! $explicitPromo->canCombineWith($candidate)) {
                    return false;
                }
            }

            return true;
        };

        $explicitProductCoupon = $explicitByBucket['product'] ?? null;

        /** @var array<int, Promotion|null> $orderCandidates */
        $orderCandidates = isset($explicitByBucket['order'])
            ? [$explicitByBucket['order']]
            : [null, ...array_values(array_filter($autoOrders, $allowsAllExplicit))];
        /** @var array<int, Promotion|null> $shippingCandidates */
        $shippingCandidates = isset($explicitByBucket['shipping'])
            ? [$explicitByBucket['shipping']]
            : [null, ...array_values(array_filter($autoShippings, $allowsAllExplicit))];

        $bestResult = [
            'promotion' => null,
            'applied_promotions' => [],
            'product_discount' => 0,
            'order_discount' => 0,
            'shipping_discount' => 0,
            'discount_total' => 0,
            'item_discounts' => [],
            'is_automatic' => false,
        ];
        $bestScore = -1;

        foreach ($orderCandidates as $ord) {
            if ($explicitProductCoupon !== null && $ord !== null && ! $explicitProductCoupon->canCombineWith($ord)) {
                continue;
            }

            foreach ($shippingCandidates as $ship) {
                if ($ship !== null) {
                    if ($explicitProductCoupon !== null && ! $explicitProductCoupon->canCombineWith($ship)) {
                        continue;
                    }
                    if ($ord !== null && ! $ord->canCombineWith($ship)) {
                        continue;
                    }
                }

                /** @var array<int, Promotion> $eligibleProductPromos */
                $eligibleProductPromos = [];
                if ($explicitProductCoupon !== null) {
                    $eligibleProductPromos[] = $explicitProductCoupon;
                }

                foreach ($autoProducts as $autoProduct) {
                    if ($ord !== null && ! $autoProduct->canCombineWith($ord)) {
                        continue;
                    }
                    if ($ship !== null && ! $autoProduct->canCombineWith($ship)) {
                        continue;
                    }
                    $eligibleProductPromos[] = $autoProduct;
                }

                if ($eligibleProductPromos === [] && $ord === null && $ship === null) {
                    continue;
                }

                $result = $this->evaluateStackedPromotions($eligibleProductPromos, $ord, $ship, $cart, $subtotal, $effectiveShipping);
                if ($result['applied_promotions'] === []) {
                    continue;
                }

                // Prefer highest total Rupiah savings; tie-break by more applied promotions (e.g. surfacing eligible free-shipping promo when shippingCost=0)
                $score = ($result['discount_total'] * 100) + count($result['applied_promotions']);

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestResult = $result;
                }
            }
        }

        return $bestResult;
    }

    /**
     * @param  array<int, int>  $existingItemDiscounts
     */
    private function calculateEligibleNonSaleSubtotal(
        Cart $cart,
        int $subtotal,
        array $existingItemDiscounts = [],
    ): int {
        $cart->loadMissing('items.variant');
        $eligibleSubtotal = 0;

        foreach ($cart->items as $item) {
            $variant = $item->variant;
            if ($variant === null || $this->isSaleVariant($variant)) {
                continue;
            }

            $lineNet = max(0, ($variant->price * $item->quantity) - ($existingItemDiscounts[$item->id] ?? 0));
            $eligibleSubtotal += $lineNet;
        }

        return min($subtotal, $eligibleSubtotal);
    }

    private function isSaleVariant(ProductVariant $variant): bool
    {
        return $variant->compare_at_price !== null && $variant->compare_at_price > $variant->price;
    }

    /**
     * @param  array<int, array{promotion: Promotion, bucket: string, is_automatic: bool, discount_amount: int}>  $applied
     * @return array{promotion: Promotion, bucket: string, is_automatic: bool, discount_amount: int}|null
     */
    private function resolvePrimaryAppliedPromotion(array $applied): ?array
    {
        if ($applied === []) {
            return null;
        }

        // Prefer explicit coupon promo as primary reference on order.promotion_id / order.coupon_code
        foreach ($applied as $entry) {
            if (! $entry['is_automatic']) {
                return $entry;
            }
        }

        usort($applied, static fn (array $a, array $b): int => $b['discount_amount'] <=> $a['discount_amount']);

        return $applied[0];
    }
}
