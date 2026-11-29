<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->string('name');
            $table->string('disk', 32)->default('r2');
            $table->string('source_path');
            $table->string('preview_path')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->timestamps();
        });

        Schema::create('collections', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->foreignId('parent_id')->nullable()->constrained('collections')->nullOnDelete();
            $table->string('slug')->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->foreignId('featured_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('facets', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->string('code')->unique();
            $table->json('name');
            $table->boolean('is_private')->default(false);
            $table->timestamps();
        });

        Schema::create('facet_values', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->foreignId('facet_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->json('name');
            $table->timestamps();

            $table->unique(['facet_id', 'code']);
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->string('slug')->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->foreignId('featured_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->unsignedInteger('weight')->default(0);
            $table->unsignedInteger('length')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->boolean('is_enabled')->default(true)->index();
            $table->boolean('is_featured')->default(false)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->integer('sort_order')->default(0);

            $table->unique(['product_id', 'asset_id']);
        });

        Schema::create('collection_product', function (Blueprint $table): void {
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->integer('sort_order')->default(0);

            $table->primary(['collection_id', 'product_id']);
        });

        Schema::create('facet_value_product', function (Blueprint $table): void {
            $table->foreignId('facet_value_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();

            $table->primary(['facet_value_id', 'product_id']);
        });

        Schema::create('option_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->json('name');
            $table->timestamps();
        });

        Schema::create('option_values', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->foreignId('option_group_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->json('name');
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku')->unique();
            $table->json('name');
            $table->unsignedBigInteger('price')->default(0);
            $table->unsignedBigInteger('compare_at_price')->nullable();
            $table->integer('stock_on_hand')->default(0);
            $table->boolean('track_inventory')->default(true);
            $table->unsignedInteger('weight')->default(0);
            $table->unsignedInteger('length')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->foreignId('featured_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->boolean('is_enabled')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('option_value_product_variant', function (Blueprint $table): void {
            $table->foreignId('option_value_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();

            $table->primary(['option_value_id', 'product_variant_id'], 'opt_val_variant_primary');
        });

        Schema::create('facet_value_product_variant', function (Blueprint $table): void {
            $table->foreignId('facet_value_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();

            $table->primary(['facet_value_id', 'product_variant_id'], 'facet_val_variant_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facet_value_product_variant');
        Schema::dropIfExists('option_value_product_variant');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('option_values');
        Schema::dropIfExists('option_groups');
        Schema::dropIfExists('facet_value_product');
        Schema::dropIfExists('collection_product');
        Schema::dropIfExists('product_assets');
        Schema::dropIfExists('products');
        Schema::dropIfExists('facet_values');
        Schema::dropIfExists('facets');
        Schema::dropIfExists('collections');
        Schema::dropIfExists('assets');
    }
};
