<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table): void {
            $table->boolean('is_flash_sale')->default(false)->index()->after('is_active');
            $table->string('flash_sale_badge', 64)->nullable()->after('is_flash_sale');
        });
    }

    public function down(): void
    {
        Schema::table('promotions', function (Blueprint $table): void {
            $table->dropIndex(['is_flash_sale']);
            $table->dropColumn(['is_flash_sale', 'flash_sale_badge']);
        });
    }
};
