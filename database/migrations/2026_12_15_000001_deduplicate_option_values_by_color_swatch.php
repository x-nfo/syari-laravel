<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('option_values')) {
            return;
        }

        $duplicates = DB::table('option_values')
            ->select('option_group_id', 'color_swatch_id')
            ->whereNotNull('color_swatch_id')
            ->groupBy('option_group_id', 'color_swatch_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        $hasPivot = Schema::hasTable('option_value_product_variant');

        foreach ($duplicates as $dup) {
            $rows = DB::table('option_values')
                ->where('option_group_id', $dup->option_group_id)
                ->where('color_swatch_id', $dup->color_swatch_id)
                ->orderBy('id')
                ->get(['id']);

            if ($rows->count() < 2) {
                continue;
            }

            $ids = $rows->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            $keepId = $ids[0];

            if ($hasPivot) {
                $counts = DB::table('option_value_product_variant')
                    ->select('option_value_id', DB::raw('COUNT(*) as total'))
                    ->whereIn('option_value_id', $ids)
                    ->groupBy('option_value_id')
                    ->pluck('total', 'option_value_id');

                $bestCount = (int) ($counts[$keepId] ?? 0);
                foreach ($ids as $candidateId) {
                    $candidateCount = (int) ($counts[$candidateId] ?? 0);
                    if ($candidateCount > $bestCount) {
                        $keepId = $candidateId;
                        $bestCount = $candidateCount;
                    }
                }
            }

            $dropIds = array_values(array_filter($ids, static fn (int $id): bool => $id !== $keepId));

            if ($hasPivot && $dropIds !== []) {
                $variantIds = DB::table('option_value_product_variant')
                    ->whereIn('option_value_id', $dropIds)
                    ->pluck('product_variant_id')
                    ->unique();

                foreach ($variantIds as $variantId) {
                    DB::table('option_value_product_variant')->insertOrIgnore([
                        'option_value_id' => $keepId,
                        'product_variant_id' => (int) $variantId,
                    ]);
                }

                DB::table('option_value_product_variant')
                    ->whereIn('option_value_id', $dropIds)
                    ->delete();
            }

            if ($dropIds !== []) {
                DB::table('option_values')->whereIn('id', $dropIds)->delete();
            }
        }
    }

    public function down(): void
    {
        // Data deduplication is intentionally irreversible.
    }
};
