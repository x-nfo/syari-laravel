<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Link free-standing image fields to the central Media Library so the same
     * asset can be reused across banners, articles, products and SEO settings.
     */
    public function up(): void
    {
        foreach (['hero_banners', 'promo_banners', 'popup_banners', 'site_settings'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->foreignId('image_asset_id')->nullable()->after('id')->constrained('assets')->nullOnDelete();
            });
        }

        Schema::table('hero_banners', function (Blueprint $table): void {
            $table->foreignId('mobile_image_asset_id')->nullable()->after('image_asset_id')->constrained('assets')->nullOnDelete();
        });

        Schema::table('articles', function (Blueprint $table): void {
            $table->foreignId('featured_image_asset_id')->nullable()->after('id')->constrained('assets')->nullOnDelete();
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('image_asset_id')->nullable()->after('featured_asset_id')->constrained('assets')->nullOnDelete();
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->foreignId('image_asset_id')->nullable()->after('featured_asset_id')->constrained('assets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('image_asset_id');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('image_asset_id');
        });

        Schema::table('articles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('featured_image_asset_id');
        });

        Schema::table('hero_banners', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('mobile_image_asset_id');
        });

        foreach (['hero_banners', 'promo_banners', 'popup_banners', 'site_settings'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('image_asset_id');
            });
        }
    }
};
