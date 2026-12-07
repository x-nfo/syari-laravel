<?php

namespace App\Console\Commands;

use App\Services\Catalog\ProductSpreadsheetSchema;
use App\Services\Catalog\SpreadsheetWriter;
use App\Services\VendureMigrationService;
use Generator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class ExportVendureProductsCommand extends Command
{
    protected $signature = 'karima:export-vendure-products
        {--connection=vendure : Database connection name for the legacy Vendure DB}
        {--format=csv : Output format (csv or xlsx)}
        {--path= : Absolute output path (default: storage/app/private/catalog-transfers/exports)}
        {--no-minor-units : Do not divide Vendure currency values by 100}
        {--include-deleted : Include soft-deleted products and variants}';

    protected $description = 'Export the legacy Vendure catalog straight to an import-ready CSV/XLSX (no ETL, Karima tables untouched)';

    public function handle(VendureMigrationService $service, SpreadsheetWriter $writer): int
    {
        $connection = (string) $this->option('connection');
        $format = strtolower((string) $this->option('format'));
        $divideMinorUnits = ! (bool) $this->option('no-minor-units');
        $includeDeleted = (bool) $this->option('include-deleted');

        if (! in_array($format, ['csv', 'xlsx'], true)) {
            $this->error("Format '{$format}' tidak didukung. Pilih: csv atau xlsx.");

            return self::FAILURE;
        }

        $path = (string) $this->option('path');
        if ($path === '') {
            $path = Storage::disk('local')->path(
                'catalog-transfers/exports/vendure-products-'.now()->format('Ymd-His').'.'.$format,
            );
        }

        $rows = $service->exportCatalogRows($connection, $divideMinorUnits, $includeDeleted);

        $stats = ['products' => 0, 'variants' => 0];
        $counted = (function () use ($rows, &$stats): Generator {
            $lastSlug = null;

            foreach ($rows as $row) {
                if ($row[0] !== $lastSlug) {
                    $stats['products']++;
                    $lastSlug = $row[0];
                }

                $stats['variants']++;

                yield $row;
            }
        })();

        $this->info("Exporting Vendure catalog from [{$connection}] to {$path}...");

        try {
            $writer->writeSingleSheet(
                absolutePath: $path,
                format: $format,
                headers: ProductSpreadsheetSchema::headers(),
                rows: $counted,
                sheetName: 'Products',
            );
        } catch (\Throwable $e) {
            $this->error('Export gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Metric', 'Total'],
            [
                ['Products', $stats['products']],
                ['Variants', $stats['variants']],
                ['File', $path],
            ],
        );

        $this->info('Export selesai.');

        return self::SUCCESS;
    }
}
