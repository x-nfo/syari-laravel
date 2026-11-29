<?php

namespace Database\Factories;

use App\Models\Asset;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Asset>
 */
class AssetFactory extends Factory
{
    protected $model = Asset::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => Str::headline(fake()->unique()->word().' '.fake()->unique()->word()),
            'alt_text' => [
                'id' => fake()->sentence(3),
                'en' => fake()->sentence(3),
            ],
            'disk' => 'public',
            'source_path' => 'assets/'.fake()->uuid().'.jpg',
            'preview_path' => null,
            'mime_type' => 'image/jpeg',
            'width' => 1200,
            'height' => 800,
            'file_size' => fake()->numberBetween(50_000, 500_000),
        ];
    }
}
