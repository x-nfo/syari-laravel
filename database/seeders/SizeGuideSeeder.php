<?php

namespace Database\Seeders;

use App\Models\SizeGuide;
use Illuminate\Database\Seeder;

class SizeGuideSeeder extends Seeder
{
    public function run(): void
    {
        SizeGuide::query()->firstOrCreate(
            ['name' => 'Gamis Regular Fit (Atasan)'],
            [
                'unit_default' => 'cm',
                'columns' => ['Size', 'Lingkar Dada', 'Panjang Badan', 'Lebar Bahu', 'Panjang Lengan'],
                'rows' => [
                    ['Size' => 'S', 'Lingkar Dada' => 96, 'Panjang Badan' => 135, 'Lebar Bahu' => 38, 'Panjang Lengan' => 58],
                    ['Size' => 'M', 'Lingkar Dada' => 102, 'Panjang Badan' => 138, 'Lebar Bahu' => 40, 'Panjang Lengan' => 59],
                    ['Size' => 'L', 'Lingkar Dada' => 108, 'Panjang Badan' => 140, 'Lebar Bahu' => 42, 'Panjang Lengan' => 60],
                    ['Size' => 'XL', 'Lingkar Dada' => 116, 'Panjang Badan' => 142, 'Lebar Bahu' => 44, 'Panjang Lengan' => 61],
                ],
                'tolerance_note' => 'Toleransi ukuran ± 1–2 cm karena produksi massal',
            ],
        );

        SizeGuide::query()->firstOrCreate(
            ['name' => 'Rok Plisket (Bawahan)'],
            [
                'unit_default' => 'cm',
                'columns' => ['Size', 'Lingkar Pinggang', 'Lingkar Pinggul', 'Panjang Rok'],
                'rows' => [
                    ['Size' => 'S', 'Lingkar Pinggang' => 64, 'Lingkar Pinggul' => 92, 'Panjang Rok' => 98],
                    ['Size' => 'M', 'Lingkar Pinggang' => 70, 'Lingkar Pinggul' => 98, 'Panjang Rok' => 100],
                    ['Size' => 'L', 'Lingkar Pinggang' => 76, 'Lingkar Pinggul' => 104, 'Panjang Rok' => 102],
                    ['Size' => 'XL', 'Lingkar Pinggang' => 84, 'Lingkar Pinggul' => 110, 'Panjang Rok' => 104],
                ],
                'tolerance_note' => 'Toleransi ukuran ± 1–2 cm; pinggang elastis menyesuaikan hingga 4 cm',
            ],
        );
    }
}
