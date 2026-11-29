<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('size_guides', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('unit_default', 8)->default('cm');
            $table->json('columns');
            $table->json('rows');
            $table->text('tolerance_note')->nullable();
            $table->timestamps();
        });

        Schema::table('collections', function (Blueprint $table): void {
            $table->foreignId('default_size_guide_id')
                ->nullable()
                ->after('is_active')
                ->constrained('size_guides')
                ->nullOnDelete();
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('size_guide_id')
                ->nullable()
                ->after('is_featured')
                ->constrained('size_guides')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('size_guide_id');
        });

        Schema::table('collections', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('default_size_guide_id');
        });

        Schema::dropIfExists('size_guides');
    }
};
