<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_rate_caches', function (Blueprint $table): void {
            $table->id();
            $table->string('cache_key')->unique();
            $table->string('origin_id');
            $table->string('destination_id');
            $table->unsignedInteger('weight_grams');
            $table->string('courier');
            $table->json('payload');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_rate_caches');
    }
};
