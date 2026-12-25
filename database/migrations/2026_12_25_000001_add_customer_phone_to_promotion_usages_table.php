<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotion_usages', function (Blueprint $table): void {
            $table->string('customer_phone', 32)->nullable()->after('customer_email');
            $table->index(['promotion_id', 'customer_phone'], 'promotion_usages_promo_phone_idx');
        });
    }

    public function down(): void
    {
        Schema::table('promotion_usages', function (Blueprint $table): void {
            $table->dropIndex('promotion_usages_promo_phone_idx');
            $table->dropColumn('customer_phone');
        });
    }
};
