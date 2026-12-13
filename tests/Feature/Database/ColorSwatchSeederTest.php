<?php

use App\Models\ColorSwatch;
use Database\Seeders\ColorSwatchSeeder;

it('seeds the vendure colour master idempotently', function (): void {
    $this->seed(ColorSwatchSeeder::class);
    $this->seed(ColorSwatchSeeder::class);

    expect(ColorSwatch::query()->count())->toBe(68)
        ->and(ColorSwatch::query()->where('code', 'dusty-pink')->firstOrFail()->colors)
        ->toBe(['#CA7F86'])
        ->and(ColorSwatch::query()->where('code', 'moss-black')->firstOrFail()->hex)
        ->toBe('#8C8C74', '#000000')
        ->and(ColorSwatch::query()->where('code', 'black')->firstOrFail()->sort_order)
        ->toBe(1);
});
