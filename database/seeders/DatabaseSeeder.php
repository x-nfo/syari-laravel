<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RbacSeeder::class,
            SizeGuideSeeder::class,
            ColorSwatchSeeder::class,
        ]);

        // Production data comes from the legacy Vendure dump via ETL, never from factories.
        // Enable explicitly with LEGACY_VENDURE_SEED=true during an environment rebuild.
        if (filter_var(config('database.vendure_seed_enabled'), FILTER_VALIDATE_BOOLEAN)) {
            $this->call(LegacyVendureSeeder::class);
        }

        // Demo accounts are only for local/testing. Run `php artisan db:seed --class=DemoUserSeeder`
        // explicitly if you need them in another environment.
        if (! app()->environment('production')) {
            $this->call(DemoUserSeeder::class);
            $this->call(DemoProductSeeder::class);
            $this->call(DemoArticleSeeder::class);
        }

        // User::factory(10)->create();

        User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );
    }
}
