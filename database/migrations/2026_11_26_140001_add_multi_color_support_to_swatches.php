<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('color_swatches', function (Blueprint $table): void {
            $table->json('colors')->nullable()->after('hex');
        });

        Schema::table('option_values', function (Blueprint $table): void {
            $table->json('color_hexes')->nullable()->after('color_hex');
        });

        // Backfill existing single-color swatches into JSON `colors` array
        DB::table('color_swatches')->orderBy('id')->each(static function (object $row): void {
            $hex = is_string($row->hex ?? null) && $row->hex !== '' ? $row->hex : '#261F1D';
            DB::table('color_swatches')
                ->where('id', $row->id)
                ->update(['colors' => json_encode([$hex])]);
        });

        // Backfill existing option_values with color_hex
        DB::table('option_values')->whereNotNull('color_hex')->orderBy('id')->each(static function (object $row): void {
            $hex = is_string($row->color_hex ?? null) ? trim($row->color_hex) : '';
            if ($hex !== '') {
                DB::table('option_values')
                    ->where('id', $row->id)
                    ->update(['color_hexes' => json_encode([$hex])]);
            }
        });

        // Seed additional popular base & two-tone Karima colors if not already present
        $now = now();
        $additions = [
            ['name' => 'Mauve', 'code' => 'mauve', 'hex' => '#B784A7', 'colors' => ['#B784A7'], 'sort_order' => 13],
            ['name' => 'Moss', 'code' => 'moss', 'hex' => '#6B7B5C', 'colors' => ['#6B7B5C'], 'sort_order' => 14],
            ['name' => 'Wood', 'code' => 'wood', 'hex' => '#7C5A43', 'colors' => ['#7C5A43'], 'sort_order' => 15],
            ['name' => 'Beige', 'code' => 'beige', 'hex' => '#E0CBB5', 'colors' => ['#E0CBB5'], 'sort_order' => 16],
            ['name' => 'Mauve & Moss', 'code' => 'mauve-moss', 'hex' => '#B784A7', 'colors' => ['#B784A7', '#6B7B5C'], 'sort_order' => 17],
            ['name' => 'Wood & Beige', 'code' => 'wood-beige', 'hex' => '#7C5A43', 'colors' => ['#7C5A43', '#E0CBB5'], 'sort_order' => 18],
        ];

        foreach ($additions as $item) {
            if (DB::table('color_swatches')->where('code', $item['code'])->doesntExist()) {
                DB::table('color_swatches')->insert([
                    'name' => $item['name'],
                    'code' => $item['code'],
                    'hex' => $item['hex'],
                    'colors' => json_encode($item['colors']),
                    'sort_order' => $item['sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('option_values', function (Blueprint $table): void {
            $table->dropColumn('color_hexes');
        });

        Schema::table('color_swatches', function (Blueprint $table): void {
            $table->dropColumn('colors');
        });
    }
};
