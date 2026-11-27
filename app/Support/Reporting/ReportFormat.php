<?php

declare(strict_types=1);

namespace App\Support\Reporting;

enum ReportFormat: string
{
    case Pdf = 'pdf';
    case Xlsx = 'xlsx';
}
