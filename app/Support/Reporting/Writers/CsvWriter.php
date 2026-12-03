<?php

declare(strict_types=1);

namespace App\Support\Reporting\Writers;

use App\Support\Reporting\ReportContext;
use App\Support\Reporting\ReportTable;
use RuntimeException;

/**
 * Machine-readable CSV (UTF-8, comma separated, one header row) for data exports (Prompt 13, §9.10.5, OFF-05). The
 * export header (RPT-13) is not written into the file, where it would break machine reading: ReportOutput::archive puts
 * it in the archive's manifest.json. Cells that a spreadsheet would run as a formula (starting with = + - @, tab or
 * carriage return) are prefixed with a single quote (OWASP "CSV injection").
 */
final class CsvWriter implements ReportWriter
{
    public function write(ReportTable $table, ReportContext $context): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new RuntimeException('Temporary memory is not available.');
        }
        try {
            fputcsv($out, array_map(self::cell(...), $table->columns), escape: '');
            foreach (array_keys($table->rows) as $index) {
                fputcsv($out, array_map(self::cell(...), $table->displayRow($index)), escape: '');
            }
            rewind($out);

            return (string) stream_get_contents($out);
        } finally {
            fclose($out);
        }
    }

    public function extension(): string
    {
        return 'csv';
    }

    public static function cell(string $text): string
    {
        // Security review S13-10: also when spaces come before the formula character.
        return preg_match('/^(\s*[=+\-@]|[\t\r])/', $text) === 1 ? "'".$text : $text;
    }
}
