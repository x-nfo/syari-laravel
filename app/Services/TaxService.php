<?php

namespace App\Services;

use App\Models\SiteSetting;

class TaxService
{
    /**
     * Calculate deterministic IDR integer tax totals after discounts.
     *
     * Tax best-practice rules:
     * - Calculated strictly AFTER product and order discounts (taxable subtotal).
     * - Third-party courier shipping is excluded unless tax_on_shipping is explicitly enabled.
     * - Supports Tax-Inclusive (catalog prices already include PPN; extracts DPP & PPN transparently)
     *   and Tax-Exclusive (adds PPN on top of taxable subtotal).
     *
     * @return array{
     *     enabled: bool,
     *     name: string,
     *     rate: float,
     *     inclusive: bool,
     *     tax_on_shipping: bool,
     *     taxable_amount: int,
     *     tax_total: int,
     *     grand_total: int,
     *     tax_id_number: string|null
     * }
     */
    public function calculate(
        int $subtotal,
        int $productDiscount,
        int $orderDiscount,
        int $shippingTotal,
        int $shippingDiscount,
        ?SiteSetting $settings = null,
    ): array {
        $config = $settings ?? SiteSetting::current();

        $netItemsSubtotal = max(0, $subtotal - max(0, $productDiscount) - max(0, $orderDiscount));
        $netShipping = max(0, $shippingTotal - max(0, $shippingDiscount));

        $enabled = (bool) $config->tax_enabled;
        $rate = max(0.0, min(100.0, round((float) $config->tax_rate, 2)));
        $name = trim((string) ($config->tax_name ?: 'PPN'));
        $inclusive = (bool) $config->tax_inclusive;
        $taxOnShipping = (bool) $config->tax_on_shipping;
        $taxIdNumber = $config->tax_id_number !== null && trim($config->tax_id_number) !== ''
            ? trim($config->tax_id_number)
            : null;

        if (! $enabled || $rate <= 0.0) {
            return [
                'enabled' => false,
                'name' => $name,
                'rate' => 0.0,
                'inclusive' => $inclusive,
                'tax_on_shipping' => $taxOnShipping,
                'taxable_amount' => 0,
                'tax_total' => 0,
                'grand_total' => $netItemsSubtotal + $netShipping,
                'tax_id_number' => null,
            ];
        }

        $taxBase = $netItemsSubtotal + ($taxOnShipping ? $netShipping : 0);

        if ($inclusive) {
            $taxTotal = (int) round(($taxBase * $rate) / (100.0 + $rate));
            $taxableAmount = max(0, $taxBase - $taxTotal);
            $grandTotal = $netItemsSubtotal + $netShipping;
        } else {
            $taxableAmount = $taxBase;
            $taxTotal = (int) round(($taxBase * $rate) / 100.0);
            $grandTotal = $netItemsSubtotal + $netShipping + $taxTotal;
        }

        return [
            'enabled' => true,
            'name' => $name,
            'rate' => $rate,
            'inclusive' => $inclusive,
            'tax_on_shipping' => $taxOnShipping,
            'taxable_amount' => $taxableAmount,
            'tax_total' => $taxTotal,
            'grand_total' => $grandTotal,
            'tax_id_number' => $taxIdNumber,
        ];
    }

    /**
     * Compute line-level tax snapshot for an order item (after line discount).
     */
    public function calculateLineTax(int $lineTotal, bool $enabled, float $rate, bool $inclusive): int
    {
        if (! $enabled || $rate <= 0.0 || $lineTotal <= 0) {
            return 0;
        }

        if ($inclusive) {
            return (int) round(($lineTotal * $rate) / (100.0 + $rate));
        }

        return (int) round(($lineTotal * $rate) / 100.0);
    }

    /**
     * Format rate nicely without trailing zeroes (e.g. 11.00 -> "11", 10.50 -> "10.5").
     */
    public static function formatRate(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.');
    }
}
