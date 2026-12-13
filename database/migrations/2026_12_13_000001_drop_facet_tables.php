<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Facets were a Vendure artefact: catalog taxonomy is owned by `collections` and
 * variant attributes by `option_groups`/`color_swatches`. Drop the leftover tables
 * (and the promotion targeting column) so the schema matches the code.
 *
 * This permanently deletes existing facet rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('facet_value_product_variant');
        Schema::dropIfExists('facet_value_product');
        Schema::dropIfExists('facet_values');
        Schema::dropIfExists('facets');

        if (Schema::hasColumn('promotions', 'target_facet_value_ids')) {
            Schema::table('promotions', function (Blueprint $table): void {
                $table->dropColumn('target_facet_value_ids');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('promotions', 'target_facet_value_ids')) {
            Schema::table('promotions', function (Blueprint $table): void {
                $table->json('target_facet_value_ids')->nullable()->after('target_product_ids');
            });
        }

        if (Schema::hasTable('facets')) {
            return;
        }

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

        Schema::create('facet_value_product', function (Blueprint $table): void {
            $table->foreignId('facet_value_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();

            $table->primary(['facet_value_id', 'product_id']);
        });

        Schema::create('facet_value_product_variant', function (Blueprint $table): void {
            $table->foreignId('facet_value_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();

            $table->primary(['facet_value_id', 'product_variant_id'], 'facet_val_variant_primary');
        });
    }
};
