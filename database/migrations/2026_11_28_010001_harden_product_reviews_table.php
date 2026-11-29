<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Deduplicate any existing multiple reviews per (product_id, user_id) before adding unique index.
        $duplicateGroups = DB::table('product_reviews')
            ->select('product_id', 'user_id')
            ->whereNotNull('user_id')
            ->groupBy('product_id', 'user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicateGroups as $group) {
            $ids = DB::table('product_reviews')
                ->where('product_id', $group->product_id)
                ->where('user_id', $group->user_id)
                ->orderByRaw("CASE state WHEN 'approved' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END")
                ->orderByDesc('id')
                ->pluck('id')
                ->all();

            $deleteIds = array_slice($ids, 1);

            if ($deleteIds !== []) {
                DB::table('product_reviews')->whereIn('id', $deleteIds)->delete();
            }
        }

        Schema::table('product_reviews', function (Blueprint $table): void {
            $table->foreignId('order_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->boolean('is_verified_purchase')->default(false)->after('rating');
            $table->index(['product_id', 'state', 'created_at'], 'product_reviews_product_state_created_idx');
            $table->unique(['product_id', 'user_id'], 'product_reviews_product_user_unique');
        });
    }

    public function down(): void
    {
        Schema::table('product_reviews', function (Blueprint $table): void {
            $table->dropUnique('product_reviews_product_user_unique');
            $table->dropIndex('product_reviews_product_state_created_idx');
            $table->dropConstrainedForeignId('order_id');
            $table->dropColumn('is_verified_purchase');
        });
    }
};
