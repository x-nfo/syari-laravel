<?php

namespace App\Data\Catalog;

readonly class ProductImportRowData
{
    /**
     * @param  array<string, string>  $rawValues
     * @param  list<string>  $collectionSlugs
     * @param  list<string>  $facetPairs
     * @param  list<string>  $galleryPaths
     * @param  list<array{name: string, code: string, display_type: string, value: string, value_code: string}>  $options
     */
    public function __construct(
        public int $rowNumber,
        public array $rawValues,
        public string $productSlug,
        public string $nameEn,
        public string $nameId,
        public string $descriptionEn,
        public string $descriptionId,
        public ?bool $isEnabled,
        public ?bool $isFeatured,
        public array $collectionSlugs,
        public bool $hasCollectionsColumn,
        public array $facetPairs,
        public bool $hasFacetsColumn,
        public ?int $weightG,
        public ?int $lengthCm,
        public ?int $widthCm,
        public ?int $heightCm,
        public string $variantSku,
        public string $variantNameEn,
        public string $variantNameId,
        public int $priceIdr,
        public ?int $compareAtPriceIdr,
        public ?int $stockOnHand,
        public ?bool $trackInventory,
        public ?int $lowStockThreshold,
        public ?int $variantWeightG,
        public ?int $variantLengthCm,
        public ?int $variantWidthCm,
        public ?int $variantHeightCm,
        public ?bool $variantIsEnabled,
        public array $options,
        public ?string $imagePath,
        public array $galleryPaths,
        public bool $hasGalleryColumn,
        public ?string $variantImagePath,
    ) {}
}
