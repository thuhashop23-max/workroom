<?php

namespace App\Exports;

use App\Services\PhoneNormalizer;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * Formula-injection-safe CSV/XLSX exporter powered by Laravel Excel.
 */
class ArrayExport implements FromArray, WithHeadings
{
    public function __construct(
        private readonly array $headings,
        private readonly array $rows,
    ) {}

    public function headings(): array
    {
        return array_map(fn ($h) => PhoneNormalizer::sanitizeSpreadsheetCell((string) $h), $this->headings);
    }

    public function array(): array
    {
        return array_map(function (array $row) {
            return array_map(
                fn ($val) => PhoneNormalizer::sanitizeSpreadsheetCell($val === null ? '' : (string) $val),
                $row
            );
        }, $this->rows);
    }
}
