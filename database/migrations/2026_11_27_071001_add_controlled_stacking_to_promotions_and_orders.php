<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table): void {
            $table->boolean('combine_with_product_discounts')->default(false)->after('is_active');
            $table->boolean('combine_with_order_discounts')->default(false)->after('combine_with_product_discounts');
            $table->boolean('combine_with_shipping_discounts')->default(true)->after('combine_with_order_discounts');
            $table->boolean('exclude_sale_items')->default(false)->after('combine_with_shipping_discounts');
        });

        // Existing shipping promotions default to combining with product & order discounts
        DB::table('promotions')
            ->where('type', 'shipping_discount')
            ->update([
                'combine_with_product_discounts' => true,
                'combine_with_order_discounts' => true,
                'combine_with_shipping_discounts' => false,
            ]);

        Schema::create('order_promotions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 64)->nullable();
            $table->string('name');
            $table->string('type');
            $table->string('bucket', 16)->default('order');
            $table->boolean('is_automatic')->default(false);
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->timestamps();

            $table->index(['order_id', 'promotion_id']);
            $table->index('promotion_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_promotions');

        Schema::table('promotions', function (Blueprint $table): void {
            $table->dropColumn([
                'combine_with_product_discounts',
                'combine_with_order_discounts',
                'combine_with_shipping_discounts',
                'exclude_sale_items',
            ]);
        });
    }
};
