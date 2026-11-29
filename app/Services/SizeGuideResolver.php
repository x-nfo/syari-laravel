<?php

namespace App\Services;

use App\Models\Product;
use App\Models\SizeGuide;

/**
 * Resolves which size guide to display on a Product Detail Page using the
 * hybrid "category default + product override" strategy:
 *
 *  1. product.size_guide_id  (explicit override)
 *  2. collection.default_size_guide_id  (category fallback)
 *  3. null  → do not render the Size Guide button
 */
class SizeGuideResolver
{
    /**
     * Relations required so resolution never triggers lazy loading (N+1).
     *
     * @var list<string>
     */
    public const array EAGER_RELATIONS = [
        'sizeGuide',
        'collections.defaultSizeGuide',
    ];

    /**
     * Resolve the effective size guide for the product, preferring the
     * product override over the collection default.
     */
    public function forProduct(Product $product): ?SizeGuide
    {
        $override = $product->relationLoaded('sizeGuide')
            ? $product->getRelation('sizeGuide')
            : $product->sizeGuide()->first();

        if ($override instanceof SizeGuide) {
            return $override;
        }

        $collections = $product->relationLoaded('collections')
            ? $product->getRelation('collections')
            : $product->collections()->get();

        foreach ($collections as $collection) {
            $guide = $collection->relationLoaded('defaultSizeGuide')
                ? $collection->getRelation('defaultSizeGuide')
                : $collection->defaultSizeGuide()->first();

            if ($guide instanceof SizeGuide) {
                return $guide;
            }
        }

        return null;
    }

    /**
     * Resolve the presentation payload (or null) for the storefront.
     *
     * @return array{id: int, name: string, unit_default: string, columns: array<int, string>, rows: array<int, array<string, string|null>>, tolerance_note: string|null}|null
     */
    public function presentationForProduct(Product $product): ?array
    {
        return $this->forProduct($product)?->toPresentationArray();
    }
}
