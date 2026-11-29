<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('image_path')->nullable()->after('featured_asset_id');
            $table->json('gallery_paths')->nullable()->after('image_path');
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->string('image_path')->nullable()->after('featured_asset_id');
        });

        Schema::table('collections', function (Blueprint $table): void {
            $table->string('image_path')->nullable()->after('featured_asset_id');
        });
    }

    public function down(): void
    {
        Schema::table('collections', function (Blueprint $table): void {
            $table->dropColumn('image_path');
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropColumn('image_path');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['image_path', 'gallery_paths']);
        });
    }
};
