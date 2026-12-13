<?php

use App\Models\ColorSwatch;
use Database\Seeders\ColorSwatchSeeder;

it('seeds the vendure colour master idempotently', function (): void {
    $this->seed(ColorSwatchSeeder::class);
    $this->seed(ColorSwatchSeeder::class);

    expect(ColorSwatch::query()->count())->toBe(68)
        ->and(ColorSwatch::query()->where('code', 'dusty-pink')->firstOrFail()->colors)
        ->toBe(['#CA7F86', '#E7D5D5', '#DCAEAE'])
        ->and(ColorSwatch::query()->where('code', 'moss-black')->firstOrFail()->hex)
        ->toBe('#8C8C74')
        ->and(ColorSwatch::query()->where('code', 'black')->firstOrFail()->sort_order)
        ->toBe(1);
});
