<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hero_banners', function (Blueprint $table): void {
            $table->string('headline')->nullable()->default(null)->change();
            $table->string('subtitle')->nullable()->default(null)->change();
            $table->string('cta_text')->nullable()->default(null)->change();
            $table->string('cta_link')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('hero_banners', function (Blueprint $table): void {
            $table->string('headline')->nullable(false)->default('')->change();
            $table->string('subtitle')->nullable(false)->default('')->change();
            $table->string('cta_text')->nullable(false)->default('Shop Collection')->change();
            $table->string('cta_link')->nullable(false)->default('/collections/all')->change();
        });
    }
};
