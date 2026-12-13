<?php

namespace Database\Seeders;

use App\Models\ColorSwatch;
use Illuminate\Database\Seeder;

/**
 * Colour master produced by the legacy Vendure ETL: the same swatches
 * `VendureMigrationService::migrateColorSwatches()` writes from `product_option.code`
 * (single hex or multi-tone codes such as "#d9c8a8/#b89f86").
 *
 * Key = ColorSwatch::code (slug of the legacy label), value = [label, hex tones].
 * Idempotent: re-running refreshes name/hex/colors in place without duplicating rows.
 */
class ColorSwatchSeeder extends Seeder
{
    /** @var array<string, array{0: string, 1: list<string>}> */
    private const SWATCHES = [
        'black' => ['Black', ['#000000']],
        'ivory' => ['Ivory', ['#F7F3EB']],
        'broken-white' => ['Broken White', ['#FAF8F5']],
        'cream' => ['Cream', ['#CEB9B8']],
        'mocha' => ['Mocha', ['#8B6B58']],
        'espresso' => ['Espresso', ['#3B2820']],
        'taupe' => ['Taupe', ['#9F8E80']],
        'burgundy' => ['Burgundy', ['#800020']],
        'dusty-pink' => ['Dusty Pink', ['#CA7F86', '#E7D5D5', '#DCAEAE']],
        'sage-green' => ['Sage Green', ['#9CAF9C']],
        'olive' => ['Olive', ['#635B49']],
        'navy' => ['Navy', ['#373557']],
        'mauve' => ['Mauve', ['#786D75']],
        'moss' => ['Moss', ['#988076', '#4E403D']],
        'wood' => ['Wood', ['#E4CACD']],
        'mauve-moss' => ['Mauve Moss', ['#786D75', '#9C8D86']],
        'wood-beige' => ['Wood Beige', ['#501515', '#D9C8A8']],
        'choco' => ['Choco', ['#A68483', '#8A655F']],
        'beige' => ['Beige', ['#D9C8A8']],
        'beige-wood' => ['Beige Wood', ['#D9C8A8', '#501515']],
        'almond' => ['Almond', ['#DBC5BA']],
        'terracotta' => ['Terracotta', ['#99422F']],
        'sage' => ['Sage', ['#CEB49C', '#9EA38F']],
        'tosca' => ['Tosca', ['#A2A09E', '#339FBD']],
        'jeans' => ['Jeans', ['#6D85B8']],
        'blue' => ['Blue', ['#86A5CE', '#A7C7E7']],
        'light-blue' => ['Light Blue', ['#D4E4F6']],
        'steel-blue' => ['Steel Blue', ['#49659F']],
        'dark-choco' => ['Dark Choco', ['#522E28']],
        'ash-grey' => ['Ash Grey', ['#C2B7BA']],
        'plum' => ['Plum', ['#714053']],
        'dusty-rose' => ['Dusty Rose', ['#C0576C']],
        'peach' => ['Peach', ['#BF847E']],
        'periwinkle' => ['Periwinkle', ['#4C509D']],
        'dark-grey' => ['Dark Grey', ['#65636D']],
        'rose-wood' => ['Rose Wood', ['#A14B5E']],
        'eggplant' => ['Eggplant', ['#6C6298']],
        'electric-blue' => ['Electric Blue', ['#2F57A0']],
        'lilac' => ['Lilac', ['#A688A4']],
        'denim-coconut' => ['Denim Coconut', ['#4D5C80']],
        'moss-black' => ['Moss Black', ['#8C8C74', '#000000']],
        'navy-steel-blue' => ['Navy Steel Blue', ['#2E324D', '#49659F']],
        'moss-eggplant' => ['Moss Eggplant', ['#9C8D86', '#4E4060']],
        'stell-blue-navy' => ['Stell Blue Navy', ['#49659F', '#2E324D']],
        'moca-black' => ['Moca Black', ['#B89F86', '#000000']],
        'black-moca' => ['Black Moca', ['#000000', '#B89F86']],
        'sky-blue' => ['Sky Blue', ['#7D91B3']],
        'pearl-grey' => ['Pearl Grey', ['#97A6BB']],
        'deep-burgundy' => ['Deep Burgundy', ['#6D355B']],
        'caramel' => ['Caramel', ['#E7AE85']],
        'moss-beige' => ['Moss Beige', ['#8C8C74', '#D9C8A8']],
        'beige-moca' => ['Beige Moca', ['#D9C8A8', '#B89F86']],
        'moca-beige' => ['Moca Beige', ['#B89F86', '#D9C8A8']],
        'black-steel-blue' => ['Black Steel Blue', ['#000000', '#49659F']],
        'steel-blue-black' => ['Steel Blue Black', ['#49659F', '#000000']],
        'moss-mauve' => ['Moss Mauve', ['#8C8C74', '#786D75']],
        'black-moss' => ['Black Moss', ['#000000', '#8C8C74']],
        'moca-moss' => ['Moca Moss', ['#B89F86', '#8C8C74']],
        'navy-moss' => ['Navy Moss', ['#2E324D', '#8C8C74']],
        'moss-navy' => ['Moss Navy', ['#8C8C74', '#2E324D']],
        'navy-beige' => ['Navy Beige', ['#2E324D', '#D9C8A8']],
        'coffee-black' => ['Coffee Black', ['#6F4E37', '#000000']],
        'pink-powder' => ['Pink Powder', ['#DEBFC5']],
        'khaki' => ['Khaki', ['#BEADA3']],
        'dusty-mauve' => ['Dusty Mauve', ['#C293A7']],
        'lime' => ['Lime', ['#BFFF00']],
        'dusty-pink-biku-coklat' => ['Dusty Pink Biku Coklat', ['#654321']],
        'dusty-pink-biku-kuning' => ['Dusty Pink Biku Kuning', ['#FFFD74']],
    ];

    public function run(): void
    {
        $sort = 0;

        foreach (self::SWATCHES as $code => [$name, $colors]) {
            ColorSwatch::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'hex' => $colors[0],
                    'colors' => $colors,
                    'sort_order' => ++$sort,
                ],
            );
        }
    }
}
