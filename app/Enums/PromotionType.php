<?php

namespace App\Enums;

enum PromotionType: string
{
    case PercentageOrder = 'percentage_order';
    case FixedOrder = 'fixed_order';
    case SpecificProductsFixedItem = 'specific_products_fixed_item';
    case SpecificProductsPercentage = 'specific_products_percentage';
    case ShippingDiscount = 'shipping_discount';

    public function label(): string
    {
        return match ($this) {
            self::PercentageOrder => 'Persentase Total Pesanan (%)',
            self::FixedOrder => 'Potongan Flat Pesanan (Rp)',
            self::SpecificProductsFixedItem => 'Potongan Flat per Produk / Koleksi (Rp)',
            self::SpecificProductsPercentage => 'Persentase Produk / Koleksi Tertentu (%)',
            self::ShippingDiscount => 'Potongan / Gratis Ongkir (Rp)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::PercentageOrder => 'Diskon % Order',
            self::FixedOrder => 'Diskon Rp Order',
            self::SpecificProductsFixedItem => 'Diskon Rp Produk',
            self::SpecificProductsPercentage => 'Diskon % Produk',
            self::ShippingDiscount => 'Gratis / Potong Ongkir',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::PercentageOrder => 'primary',
            self::FixedOrder => 'success',
            self::SpecificProductsFixedItem, self::SpecificProductsPercentage => 'info',
            self::ShippingDiscount => 'warning',
        };
    }

    public function isPercentage(): bool
    {
        return in_array($this, [self::PercentageOrder, self::SpecificProductsPercentage], true);
    }

    public function targetsProducts(): bool
    {
        return in_array($this, [self::SpecificProductsFixedItem, self::SpecificProductsPercentage], true);
    }

    public function isShipping(): bool
    {
        return $this === self::ShippingDiscount;
    }

    public function bucket(): string
    {
        return match (true) {
            $this->targetsProducts() => 'product',
            $this->isShipping() => 'shipping',
            default => 'order',
        };
    }
}
