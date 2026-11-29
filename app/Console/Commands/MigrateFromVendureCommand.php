<?php

namespace App\Console\Commands;

use App\Services\VendureMigrationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class MigrateFromVendureCommand extends Command
{
    protected $signature = 'karima:migrate-vendure
        {--connection=vendure_legacy : Database connection name for legacy Vendure DB}
        {--no-minor-units : Do not divide Vendure currency values by 100}
        {--dry-run : Write into an outer transaction and roll back at the end}
        {--no-transaction : Skip the outer transaction (useful when the target is SQLite)}';

    protected $description = 'Idempotently migrate Karima catalog, users (with bcrypt hashes), orders, and CMS content from Vendure PostgreSQL';

    public function handle(VendureMigrationService $service): int
    {
        $connection = (string) $this->option('connection');
        $divideMinorUnits = ! (bool) $this->option('no-minor-units');
        $dryRun = (bool) $this->option('dry-run');
        $useTransaction = ! (bool) $this->option('no-transaction');

        $this->info("Starting Karima migration from [{$connection}]".($dryRun ? ' (DRY RUN)' : '').'...');

        if ($dryRun) {
            DB::beginTransaction();
        }

        try {
            $counts = $useTransaction && ! $dryRun
                ? $service->migrateAtomically($connection, $divideMinorUnits)
                : $service->migrate($connection, $divideMinorUnits);

            if ($dryRun) {
                DB::rollBack();
                $this->warn('Dry run complete — all database changes rolled back.');
            } else {
                $this->info('Migration completed successfully.');
            }
        } catch (Throwable $e) {
            if ($dryRun) {
                DB::rollBack();
            }

            $this->error('Migration failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $rows = [];
        foreach ($counts as $entity => $total) {
            $rows[] = [$entity, $total];
        }

        $this->table(['Entity', 'Migrated Count'], $rows);

        return self::SUCCESS;
    }
}
