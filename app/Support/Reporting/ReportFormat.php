<?php

declare(strict_types=1);

namespace App\Support\Reporting;

enum ReportFormat: string
{
    case Pdf = 'pdf';
    case Xlsx = 'xlsx';
    // Prompt 13 (§9.10.5, OFF-05): machine-readable data exports, written only inside ZIP archives (ReportOutput::archive).
    case Csv = 'csv';
}
