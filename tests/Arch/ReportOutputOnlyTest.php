<?php

declare(strict_types=1);

// Prompt 04 task 7 (RPT-13, §17.4): all exports go through App\Support\Reporting\ReportOutput, so every export
// passes the mandatory OutputFilter steps (D-59 suppression from Prompt 34) and is audited.

arch('PDF and XLSX libraries are used only by the report writers')
    ->expect(['Dompdf', 'OpenSpout', 'PhpOffice', 'Barryvdh', 'Spatie\Browsershot', 'Maatwebsite', 'Mpdf', 'TCPDF'])
    ->toOnlyBeUsedIn('App\Support\Reporting\Writers');

arch('report writers are used only inside the reporting service')
    ->expect('App\Support\Reporting\Writers')
    ->toOnlyBeUsedIn('App\Support\Reporting');
