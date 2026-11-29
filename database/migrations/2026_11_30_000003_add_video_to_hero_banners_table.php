<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hero_banners', function (Blueprint $table): void {
            $table->foreignId('video_asset_id')->nullable()->after('image_asset_id')->constrained('assets')->nullOnDelete();
            $table->foreignId('mobile_video_asset_id')->nullable()->after('mobile_image_asset_id')->constrained('assets')->nullOnDelete();
            $table->string('video_url')->default('')->after('mobile_image_url');
            $table->string('mobile_video_url')->default('')->after('video_url');
        });
    }

    public function down(): void
    {
        Schema::table('hero_banners', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('mobile_video_asset_id');
            $table->dropConstrainedForeignId('video_asset_id');
            $table->dropColumn(['video_url', 'mobile_video_url']);
        });
    }
};
