<?php

namespace App\Services\Catalog;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;

class SpreadsheetWriter
{
    /**
     * Write a single-sheet XLSX or UTF-8 BOM CSV file from a header list and row iterable.
     *
     * @param  list<string>  $headers
     * @param  iterable<int, list<bool|float|int|string|null>>  $rows
     */
    public function writeSingleSheet(
        string $absolutePath,
        string $format,
        array $headers,
        iterable $rows,
        string $sheetName = 'Products',
    ): void {
        $this->ensureDirectoryExists($absolutePath);

        if ($format === 'csv') {
            $this->writeCsv($absolutePath, $headers, $rows);

            return;
        }

        $this->writeMultiSheetXlsx($absolutePath, [
            [
                'name' => $sheetName,
                'headers' => $headers,
                'rows' => $rows,
            ],
        ]);
    }

    /**
     * Write a multi-sheet XLSX workbook with styled header rows.
     *
     * @param  list<array{name: string, headers: list<string>, rows: iterable<int, list<bool|float|int|string|null>>}>  $sheets
     */
    public function writeMultiSheetXlsx(string $absolutePath, array $sheets): void
    {
        $this->ensureDirectoryExists($absolutePath);

        $writer = new XlsxWriter;
        $writer->setCreator('Karima Syari');
        $writer->openToFile($absolutePath);

        $headerStyle = (new Style)
            ->setFontBold()
            ->setBackgroundColor('F5F0EB')
            ->setFontColor('261F1D');

        try {
            foreach ($sheets as $index => $sheetDef) {
                $sheet = $index === 0
                    ? $writer->getCurrentSheet()
                    : $writer->addNewSheetAndMakeItCurrent();

                $sheet->setName($sheetDef['name']);

                $writer->addRow(Row::fromValues($sheetDef['headers'], $headerStyle));

                foreach ($sheetDef['rows'] as $rowValues) {
                    $sanitized = array_map(
                        static fn (bool|float|int|string|null $cell): bool|float|int|string|null => ProductSpreadsheetSchema::sanitizeExportCell($cell),
                        $rowValues,
                    );
                    $writer->addRow(Row::fromValues($sanitized));
                }
            }
        } finally {
            $writer->close();
        }
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<int, list<bool|float|int|string|null>>  $rows
     */
    private function writeCsv(string $absolutePath, array $headers, iterable $rows): void
    {
        $handle = fopen($absolutePath, 'w');
        if ($handle === false) {
            throw new RuntimeException("Gagal membuka file CSV untuk ditulis: {$absolutePath}");
        }

        try {
            // UTF-8 BOM for Microsoft Excel compatibility in Indonesia
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);

            foreach ($rows as $rowValues) {
                $csvRow = array_map(static function (bool|float|int|string|null $cell): string {
                    $safe = ProductSpreadsheetSchema::sanitizeExportCell($cell);
                    if ($safe === null) {
                        return '';
                    }
                    if (is_bool($safe)) {
                        return $safe ? '1' : '0';
                    }

                    return (string) $safe;
                }, $rowValues);

                fputcsv($handle, $csvRow);
            }
        } finally {
            fclose($handle);
        }
    }

    private function ensureDirectoryExists(string $absolutePath): void
    {
        $dir = dirname($absolutePath);
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("Gagal membuat direktori penyimpanan: {$dir}");
        }
    }
}
