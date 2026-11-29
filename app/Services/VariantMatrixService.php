<?php

namespace App\Services;

use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VariantMatrixService
{
    /**
     * Generate Cartesian product variants from a product's OptionGroups (2D / 3D / N-D).
     * Skips combinations that already exist so existing prices/stocks/images are preserved.
     *
     * @return int Number of newly created variants
     */
    public function generateMissingVariants(Product $product, int $defaultPrice = 0, int $defaultStock = 0): int
    {
        $product->load('optionGroups.values', 'variants.optionValues');

        /** @var array<int, array<int, OptionValue>> $groupValueLists */
        $groupValueLists = [];
        foreach ($product->optionGroups as $group) {
            if ($group->values->isNotEmpty()) {
                $groupValueLists[] = $group->values->values()->all();
            }
        }

        if ($groupValueLists === []) {
            return 0;
        }

        $combinations = $this->cartesianProduct($groupValueLists);

        // Build set of existing option_value_id signatures
        $existingSignatures = [];
        foreach ($product->variants as $variant) {
            $ids = $variant->optionValues->pluck('id')->map(static fn ($id): int => (int) $id)->sort()->values()->all();
            if ($ids !== []) {
                $existingSignatures[implode('-', $ids)] = true;
            }
        }

        $createdCount = 0;

        DB::transaction(function () use ($product, $combinations, $existingSignatures, $defaultPrice, $defaultStock, &$createdCount): void {
            $skuPrefix = strtoupper(Str::slug($product->slug));

            foreach ($combinations as $combo) {
                $valueIds = array_map(static fn (OptionValue $v): int => $v->id, $combo);
                sort($valueIds);
                $signature = implode('-', $valueIds);

                if (isset($existingSignatures[$signature])) {
                    continue;
                }

                $nameId = implode(' / ', array_map(
                    static fn (OptionValue $v): string => (string) $v->getTranslation('name', 'id'),
                    $combo,
                ));
                $nameEn = implode(' / ', array_map(
                    static fn (OptionValue $v): string => (string) ($v->getTranslation('name', 'en') ?: $v->getTranslation('name', 'id')),
                    $combo,
                ));
                $skuSuffix = strtoupper(implode('-', array_map(
                    static fn (OptionValue $v): string => Str::slug($v->code),
                    $combo,
                )));

                $sku = $this->uniqueSku("{$skuPrefix}-{$skuSuffix}");

                $variant = ProductVariant::query()->create([
                    'product_id' => $product->id,
                    'sku' => $sku,
                    'name' => ['id' => $nameId, 'en' => $nameEn],
                    'price' => $defaultPrice,
                    'stock_on_hand' => $defaultStock,
                    'track_inventory' => true,
                    'is_enabled' => true,
                ]);

                $variant->optionValues()->sync($valueIds);
                $createdCount++;
            }
        });

        return $createdCount;
    }

    /**
     * @param  array<int, array<int, OptionValue>>  $sets
     * @return array<int, array<int, OptionValue>>
     */
    private function cartesianProduct(array $sets): array
    {
        $result = [[]];

        foreach ($sets as $set) {
            $next = [];
            foreach ($result as $existing) {
                foreach ($set as $item) {
                    $next[] = [...$existing, $item];
                }
            }
            $result = $next;
        }

        return $result;
    }

    private function uniqueSku(string $baseSku): string
    {
        $candidate = $baseSku;
        $counter = 1;

        while (ProductVariant::withTrashed()->where('sku', $candidate)->exists()) {
            $counter++;
            $candidate = "{$baseSku}-{$counter}";
        }

        return $candidate;
    }
}
