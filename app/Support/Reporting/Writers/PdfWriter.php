<?php

declare(strict_types=1);

namespace App\Support\Reporting\Writers;

use App\Support\Reporting\ReportContext;
use App\Support\Reporting\ReportTable;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * PDF output with dompdf (ADR 0007). Remote resources and embedded PHP are disabled; the HTML is a Blade view with
 * escaped content only.
 *
 * @internal
 */
final class PdfWriter implements ReportWriter
{
    public function write(ReportTable $table, ReportContext $context): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot([resource_path('views/reports')]);
        $options->setDefaultFont('DejaVu Sans');
        $options->setTempDir(sys_get_temp_dir());
        $options->setFontCache(storage_path('framework/cache'));

        $rows = [];
        foreach (array_keys($table->rows) as $i) {
            $rows[] = $table->displayRow($i);
        }

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('reports.pdf', [
            'table' => $table,
            'rows' => $rows,
            'header' => $context->headerLines(),
        ])->render());
        $dompdf->setPaper('A4', count($table->columns) > 6 ? 'landscape' : 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function extension(): string
    {
        return 'pdf';
    }
}
