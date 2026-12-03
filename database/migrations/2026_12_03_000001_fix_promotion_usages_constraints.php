<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotion_usages', function (Blueprint $table): void {
            $table->unique(['promotion_id', 'order_id'], 'promotion_usages_promo_order_unique');
            $table->index(['promotion_id', 'customer_email'], 'promotion_usages_promo_email_idx');
            $table->index(['promotion_id', 'user_id'], 'promotion_usages_promo_user_idx');
            $table->dropUnique('promotion_usages_promotion_email_unique');
        });
    }

    public function down(): void
    {
        Schema::table('promotion_usages', function (Blueprint $table): void {
            $table->unique(['promotion_id', 'customer_email'], 'promotion_usages_promotion_email_unique');
            $table->dropUnique('promotion_usages_promo_order_unique');
            $table->dropIndex('promotion_usages_promo_email_idx');
            $table->dropIndex('promotion_usages_promo_user_idx');
        });
    }
};
