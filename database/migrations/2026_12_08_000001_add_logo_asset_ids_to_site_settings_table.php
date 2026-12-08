<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->foreignId('logo_asset_id')->nullable()->after('logo_path')->constrained('assets')->nullOnDelete();
            $table->foreignId('logo_white_asset_id')->nullable()->after('logo_white_path')->constrained('assets')->nullOnDelete();
            $table->foreignId('footer_logo_asset_id')->nullable()->after('footer_logo_path')->constrained('assets')->nullOnDelete();
            $table->foreignId('favicon_asset_id')->nullable()->after('favicon_path')->constrained('assets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('logo_asset_id');
            $table->dropConstrainedForeignId('logo_white_asset_id');
            $table->dropConstrainedForeignId('footer_logo_asset_id');
            $table->dropConstrainedForeignId('favicon_asset_id');
        });
    }
};
