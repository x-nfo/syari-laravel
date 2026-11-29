<?php

namespace App\Enums;

enum CatalogTransferType: string
{
    case ProductExport = 'product_export';
    case ProductImport = 'product_import';

    public function label(): string
    {
        return match ($this) {
            self::ProductExport => 'Export Produk',
            self::ProductImport => 'Import Produk',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::ProductExport => 'info',
            self::ProductImport => 'primary',
        };
    }
}
