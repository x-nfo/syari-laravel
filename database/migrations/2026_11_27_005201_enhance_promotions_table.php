<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table): void {
            $table->unsignedBigInteger('max_discount_amount')->nullable()->after('discount_value');
            $table->json('target_collection_ids')->nullable()->after('target_product_ids');
            $table->unsignedInteger('per_customer_limit')->nullable()->after('usage_limit');
        });
    }

    public function down(): void
    {
        Schema::table('promotions', function (Blueprint $table): void {
            $table->dropColumn([
                'max_discount_amount',
                'target_collection_ids',
                'per_customer_limit',
            ]);
        });
    }
};
