<?php

declare(strict_types=1);

namespace App\Support\Reporting\Writers;

use App\Support\Money\Money;
use App\Support\Reporting\ReportContext;
use App\Support\Reporting\ReportTable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * XLSX output with OpenSpout (ADR 0007). OpenSpout writes rows to disk as it goes; the table itself is still held
 * in memory (ReportTable), so very large exports are a Prompt 37 concern. Money is written as text
 * ("1250.50 LRD"), so no value passes through a float.
 *
 * Formula injection: OpenSpout turns a text cell starting with "=" into a formula. Every text cell — title,
 * header lines, column headings and data — that starts with "=" gets a leading apostrophe, so it stays text.
 * Other leading characters (+ - @) are inert in XLSX and are left alone, so phone numbers such as "+231…" are
 * unchanged.
 *
 * @internal
 */
final class XlsxWriter implements ReportWriter
{
    public function write(ReportTable $table, ReportContext $context): string
    {
        $path = tempnam(sys_get_temp_dir(), 'alt-xlsx-');
        if ($path === false) {
            throw new \RuntimeException('No temporary file for the export.');
        }

        try {
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->addRow(Row::fromValues([self::text($table->title)]));
            foreach ($context->headerLines() as $label => $value) {
                $writer->addRow(Row::fromValues([self::text($label), self::text($value)]));
            }
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(array_map(self::text(...), $table->columns)));

            foreach ($table->rows as $row) {
                $writer->addRow(Row::fromValues(array_map(
                    fn ($cell) => match (true) {
                        $cell instanceof Money => (string) $cell,
                        is_string($cell) => self::text($cell),
                        default => $cell,
                    },
                    $row,
                )));
            }
            $writer->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    public static function text(string $value): string
    {
        return str_starts_with($value, '=') ? "'".$value : $value;
    }

    public function extension(): string
    {
        return 'xlsx';
    }
}
