<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('color_swatches', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('code')->unique();
            $table->string('hex', 20)->default('#261F1D');
            $table->string('image_path')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('option_groups', function (Blueprint $table): void {
            $table->string('display_type', 32)->default('pill')->after('name');
        });

        Schema::table('option_values', function (Blueprint $table): void {
            $table->string('color_hex', 20)->nullable()->after('name');
            $table->string('swatch_image_path')->nullable()->after('color_hex');
            $table->foreignId('color_swatch_id')->nullable()->after('swatch_image_path')->constrained('color_swatches')->nullOnDelete();
        });

        $now = now();
        $defaults = [
            ['name' => 'Black', 'code' => 'black', 'hex' => '#1C1917', 'sort_order' => 1],
            ['name' => 'Ivory', 'code' => 'ivory', 'hex' => '#F7F3EB', 'sort_order' => 2],
            ['name' => 'Broken White', 'code' => 'broken-white', 'hex' => '#FAF8F5', 'sort_order' => 3],
            ['name' => 'Cream', 'code' => 'cream', 'hex' => '#EFE5D5', 'sort_order' => 4],
            ['name' => 'Mocha', 'code' => 'mocha', 'hex' => '#8B6B58', 'sort_order' => 5],
            ['name' => 'Espresso', 'code' => 'espresso', 'hex' => '#3B2820', 'sort_order' => 6],
            ['name' => 'Taupe', 'code' => 'taupe', 'hex' => '#9F8E80', 'sort_order' => 7],
            ['name' => 'Burgundy', 'code' => 'burgundy', 'hex' => '#4A201E', 'sort_order' => 8],
            ['name' => 'Dusty Pink', 'code' => 'dusty-pink', 'hex' => '#C99699', 'sort_order' => 9],
            ['name' => 'Sage Green', 'code' => 'sage-green', 'hex' => '#9CAF9C', 'sort_order' => 10],
            ['name' => 'Olive', 'code' => 'olive', 'hex' => '#666E4C', 'sort_order' => 11],
            ['name' => 'Navy', 'code' => 'navy', 'hex' => '#1E2A44', 'sort_order' => 12],
        ];

        foreach ($defaults as $item) {
            DB::table('color_swatches')->insert([
                ...$item,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('option_values', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('color_swatch_id');
            $table->dropColumn(['color_hex', 'swatch_image_path']);
        });

        Schema::table('option_groups', function (Blueprint $table): void {
            $table->dropColumn('display_type');
        });

        Schema::dropIfExists('color_swatches');
    }
};
