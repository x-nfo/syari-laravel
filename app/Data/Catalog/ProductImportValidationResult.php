<?php

namespace App\Data\Catalog;

readonly class ProductImportValidationResult
{
    /**
     * @param  list<string>  $fatalErrors
     * @param  list<array{row: int, slug: string, sku: string, column: string, message: string}>  $rowErrors
     * @param  list<array{row: int, slug: string, sku: string, message: string}>  $warnings
     * @param  array<string, list<ProductImportRowData>>  $validGroups
     * @param  list<array{row_number: int, values: array<string, string>, errors: list<string>}>  $failedRows
     */
    public function __construct(
        public array $fatalErrors,
        public array $rowErrors,
        public array $warnings,
        public array $validGroups,
        public array $failedRows,
        public int $totalRows,
        public int $validRows,
        public int $errorRows,
        public int $productsToCreate,
        public int $productsToUpdate,
        public int $variantsToCreate,
        public int $variantsToUpdate,
    ) {}

    public function hasFatalErrors(): bool
    {
        return $this->fatalErrors !== [];
    }

    public function canImportAny(): bool
    {
        return ! $this->hasFatalErrors() && $this->validGroups !== [];
    }

    /**
     * Compact array summary safe to store in Livewire state or JSON columns.
     *
     * @return array<string, mixed>
     */
    public function toSummaryArray(int $maxItems = 50): array
    {
        return [
            'fatal_errors' => $this->fatalErrors,
            'row_errors' => array_slice($this->rowErrors, 0, $maxItems),
            'row_errors_total' => count($this->rowErrors),
            'warnings' => array_slice($this->warnings, 0, $maxItems),
            'warnings_total' => count($this->warnings),
            'total_rows' => $this->totalRows,
            'valid_rows' => $this->validRows,
            'error_rows' => $this->errorRows,
            'products_to_create' => $this->productsToCreate,
            'products_to_update' => $this->productsToUpdate,
            'variants_to_create' => $this->variantsToCreate,
            'variants_to_update' => $this->variantsToUpdate,
            'can_import_any' => $this->canImportAny(),
        ];
    }
}
