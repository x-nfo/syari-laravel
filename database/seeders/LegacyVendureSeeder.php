<?php

namespace Database\Seeders;

use App\Services\VendureMigrationService;
use Illuminate\Database\Seeder;

/**
 * Seeds a fresh Karima database from the legacy Vendure PostgreSQL dump.
 *
 * The actual ETL lives in VendureMigrationService so there is a single source of truth:
 *   php artisan karima:migrate-vendure
 * or
 *   php artisan db:seed --class="Database\Seeders\LegacyVendureSeeder"
 *
 * Both paths are idempotent and can be re-run before cutover for a final sync.
 */
class LegacyVendureSeeder extends Seeder
{
    public function run(VendureMigrationService $service): void
    {
        $connection = (string) config('database.vendure_seed_connection', 'vendure_legacy');
        $divideMinorUnits = (bool) config('database.vendure_seed_divide_minor_units', true);

        $this->command?->info("Seeding Karima from legacy Vendure [{$connection}]...");

        $counts = $service->migrate($connection, $divideMinorUnits);

        $this->command?->table(
            ['Entity', 'Rows'],
            collect($counts)->map(fn (int $total, string $entity): array => [$entity, $total])->values()->all(),
        );

        $this->command?->info('Legacy seed complete.');
    }
}
