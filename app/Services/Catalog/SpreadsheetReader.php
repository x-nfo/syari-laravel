<?php

namespace App\Services\Catalog;

use DateTimeInterface;
use Generator;
use League\Csv\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Reader\XLSX\Sheet;
use RuntimeException;

class SpreadsheetReader
{
    /**
     * Detect file format from extension.
     */
    public function detectFormat(string $pathOrFilename): string
    {
        $ext = strtolower(pathinfo($pathOrFilename, PATHINFO_EXTENSION));

        return $ext === 'xlsx' ? 'xlsx' : 'csv';
    }

    /**
     * Read normalized header column names from the first non-empty row.
     *
     * @return list<string>
     */
    public function readHeaders(string $absolutePath, ?string $format = null): array
    {
        $resolvedFormat = $format ?? $this->detectFormat($absolutePath);

        return $resolvedFormat === 'xlsx'
            ? $this->readXlsxHeaders($absolutePath)
            : $this->readCsvHeaders($absolutePath);
    }

    /**
     * Stream associative data rows (header => cell value) with 1-based Excel row numbers.
     *
     * @return Generator<int, array{row_number: int, values: array<string, string>}>
     */
    public function iterateRows(string $absolutePath, ?string $format = null): Generator
    {
        $resolvedFormat = $format ?? $this->detectFormat($absolutePath);

        if ($resolvedFormat === 'xlsx') {
            yield from $this->iterateXlsxRows($absolutePath);

            return;
        }

        yield from $this->iterateCsvRows($absolutePath);
    }

    /**
     * @return list<string>
     */
    private function readXlsxHeaders(string $absolutePath): array
    {
        $reader = new XlsxReader;
        $reader->open($absolutePath);

        try {
            $targetSheet = $this->findPrimaryXlsxSheet($reader);
            if ($targetSheet === null) {
                return [];
            }

            foreach ($targetSheet->getRowIterator() as $row) {
                $raw = $this->normalizeRawRow($row->toArray());
                if ($this->isRowBlank($raw)) {
                    continue;
                }

                return $this->normalizeHeaderRow($raw);
            }

            return [];
        } finally {
            $reader->close();
        }
    }

    /**
     * @return Generator<int, array{row_number: int, values: array<string, string>}>
     */
    private function iterateXlsxRows(string $absolutePath): Generator
    {
        $reader = new XlsxReader;
        $reader->open($absolutePath);

        try {
            $targetSheet = $this->findPrimaryXlsxSheet($reader);
            if ($targetSheet === null) {
                return;
            }

            $headers = null;
            $rowNumber = 0;

            foreach ($targetSheet->getRowIterator() as $row) {
                $rowNumber++;
                $raw = $this->normalizeRawRow($row->toArray());

                if ($this->isRowBlank($raw)) {
                    continue;
                }

                if ($headers === null) {
                    $headers = $this->normalizeHeaderRow($raw);

                    continue;
                }

                yield [
                    'row_number' => $rowNumber,
                    'values' => $this->mapRowToHeaders($headers, $raw),
                ];
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * Prefer a sheet named "Products" (case-insensitive) if present; otherwise use the first sheet.
     */
    private function findPrimaryXlsxSheet(XlsxReader $reader): ?Sheet
    {
        $firstSheet = null;

        foreach ($reader->getSheetIterator() as $sheet) {
            if ($firstSheet === null) {
                $firstSheet = $sheet;
            }

            if (strtolower(trim($sheet->getName())) === 'products') {
                return $sheet;
            }
        }

        return $firstSheet;
    }

    /**
     * @return list<string>
     */
    private function readCsvHeaders(string $absolutePath): array
    {
        $csv = $this->openCsvReader($absolutePath);

        foreach ($csv->getRecords() as $record) {
            $raw = $this->normalizeRawRow(array_values($record));
            if ($this->isRowBlank($raw)) {
                continue;
            }

            return $this->normalizeHeaderRow($raw);
        }

        return [];
    }

    /**
     * @return Generator<int, array{row_number: int, values: array<string, string>}>
     */
    private function iterateCsvRows(string $absolutePath): Generator
    {
        $csv = $this->openCsvReader($absolutePath);
        $headers = null;
        $rowNumber = 0;

        foreach ($csv->getRecords() as $record) {
            $rowNumber++;
            $raw = $this->normalizeRawRow(array_values($record));

            if ($this->isRowBlank($raw)) {
                continue;
            }

            if ($headers === null) {
                $headers = $this->normalizeHeaderRow($raw);

                continue;
            }

            yield [
                'row_number' => $rowNumber,
                'values' => $this->mapRowToHeaders($headers, $raw),
            ];
        }
    }

    /**
     * @return CsvReader<array<int|string, string|null>>
     */
    private function openCsvReader(string $absolutePath): CsvReader
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            throw new RuntimeException("File tidak ditemukan atau tidak dapat dibaca: {$absolutePath}");
        }

        $delimiter = $this->detectCsvDelimiter($absolutePath);

        $csv = CsvReader::from($absolutePath, 'r');
        $csv->setDelimiter($delimiter);
        $csv->skipInputBOM();

        return $csv;
    }

    /**
     * Detect comma vs semicolon delimiter from the first line (Indonesian Excel frequently saves CSV with ';').
     */
    private function detectCsvDelimiter(string $absolutePath): string
    {
        $handle = fopen($absolutePath, 'r');
        if ($handle === false) {
            return ',';
        }

        $firstLine = fgets($handle, 8192);
        fclose($handle);

        if (! is_string($firstLine)) {
            return ',';
        }

        $semicolons = substr_count($firstLine, ';');
        $commas = substr_count($firstLine, ',');

        return $semicolons > $commas ? ';' : ',';
    }

    /**
     * @param  array<int, mixed>  $values
     * @return list<string>
     */
    private function normalizeRawRow(array $values): array
    {
        $normalized = [];

        foreach ($values as $value) {
            if ($value === null) {
                $normalized[] = '';
            } elseif (is_bool($value)) {
                $normalized[] = $value ? '1' : '0';
            } elseif ($value instanceof DateTimeInterface) {
                $normalized[] = $value->format('Y-m-d H:i:s');
            } elseif (is_scalar($value)) {
                $normalized[] = $this->stripBom((string) $value);
            } else {
                $normalized[] = '';
            }
        }

        return $normalized;
    }

    /**
     * @param  list<string>  $raw
     * @return list<string>
     */
    private function normalizeHeaderRow(array $raw): array
    {
        return array_map(
            static fn (string $cell): string => strtolower(trim($cell)),
            $raw,
        );
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string>  $values
     * @return array<string, string>
     */
    private function mapRowToHeaders(array $headers, array $values): array
    {
        $mapped = [];

        foreach ($headers as $index => $header) {
            if ($header === '') {
                continue;
            }

            $mapped[$header] = ProductSpreadsheetSchema::normalizeImportedString($values[$index] ?? '');
        }

        return $mapped;
    }

    /**
     * @param  list<string>  $values
     */
    private function isRowBlank(array $values): bool
    {
        foreach ($values as $val) {
            if (trim($val) !== '') {
                return false;
            }
        }

        return true;
    }

    private function stripBom(string $text): string
    {
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            return substr($text, 3);
        }

        return $text;
    }
}
