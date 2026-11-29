<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('popup_banners', function (Blueprint $table): void {
            $table->string('cta_text', 80)->nullable()->after('link_url');
            $table->string('coupon_code', 64)->nullable()->after('cta_text');
            $table->string('show_on_pages', 24)->default('all_storefront')->after('delay');
            $table->integer('sort_order')->default(0)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('popup_banners', function (Blueprint $table): void {
            $table->dropColumn([
                'cta_text',
                'coupon_code',
                'show_on_pages',
                'sort_order',
            ]);
        });
    }
};
