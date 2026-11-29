<?php

namespace App\Console\Commands;

use App\Services\VendureMigrationService;
use Illuminate\Console\Command;

class VerifyVendureMigrationCommand extends Command
{
    protected $signature = 'karima:verify-migration
        {--connection=vendure_legacy : Database connection name for legacy Vendure DB}
        {--no-minor-units : Do not divide Vendure currency values by 100}';

    protected $description = 'Verify row count and revenue parity between legacy Vendure DB and migrated Laravel DB';

    public function handle(VendureMigrationService $service): int
    {
        $connection = (string) $this->option('connection');
        $divideMinorUnits = ! (bool) $this->option('no-minor-units');

        $checks = $service->verify($connection, $divideMinorUnits);

        $rows = [];
        $allMatched = true;

        foreach ($checks as $metric => $result) {
            if (! $result['match']) {
                $allMatched = false;
            }

            $rows[] = [
                $metric,
                $result['source'],
                $result['target'],
                $result['match'] ? 'MATCH' : 'MISMATCH',
            ];
        }

        $this->table(['Metric', 'Vendure (Source)', 'Laravel (Target)', 'Status'], $rows);

        if (! $allMatched) {
            $this->error('Migration parity check detected mismatches.');

            return self::FAILURE;
        }

        $this->info('All migration parity checks matched 100%.');

        return self::SUCCESS;
    }
}
