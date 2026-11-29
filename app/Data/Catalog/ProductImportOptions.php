<?php

namespace App\Data\Catalog;

use App\Enums\ProductImportMode;
use App\Enums\ProductImportStockPolicy;

readonly class ProductImportOptions
{
    public function __construct(
        public ProductImportMode $mode = ProductImportMode::Upsert,
        public ProductImportStockPolicy $stockPolicy = ProductImportStockPolicy::IgnoreExisting,
        public bool $restoreTrashed = false,
        public bool $syncEmptyCollections = false,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $modeRaw = isset($data['mode']) && is_string($data['mode']) ? $data['mode'] : ProductImportMode::Upsert->value;
        $stockRaw = isset($data['stock_policy']) && is_string($data['stock_policy']) ? $data['stock_policy'] : ProductImportStockPolicy::IgnoreExisting->value;

        return new self(
            mode: ProductImportMode::tryFrom($modeRaw) ?? ProductImportMode::Upsert,
            stockPolicy: ProductImportStockPolicy::tryFrom($stockRaw) ?? ProductImportStockPolicy::IgnoreExisting,
            restoreTrashed: (bool) ($data['restore_trashed'] ?? false),
            syncEmptyCollections: (bool) ($data['sync_empty_collections'] ?? false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode->value,
            'stock_policy' => $this->stockPolicy->value,
            'restore_trashed' => $this->restoreTrashed,
            'sync_empty_collections' => $this->syncEmptyCollections,
        ];
    }
}
