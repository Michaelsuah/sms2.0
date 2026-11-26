<?php

declare(strict_types=1);

namespace App\Support\Reporting\Writers;

use App\Support\Money\Money;
use App\Support\Reporting\ReportContext;
use App\Support\Reporting\ReportTable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * XLSX output with OpenSpout (ADR 0007): streams rows, so large exports stay within memory on the KVM 4 host.
 * Money is written as two cells' worth of text ("1250.50 LRD") so no value passes through a float.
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
            $writer->addRow(Row::fromValues([$table->title]));
            foreach ($context->headerLines() as $label => $value) {
                $writer->addRow(Row::fromValues([$label, $value]));
            }
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues($table->columns));

            foreach ($table->rows as $row) {
                $writer->addRow(Row::fromValues(array_map(
                    fn ($cell) => $cell instanceof Money ? (string) $cell : $cell,
                    $row,
                )));
            }
            $writer->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    public function extension(): string
    {
        return 'xlsx';
    }
}
