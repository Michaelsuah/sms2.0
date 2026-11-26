<?php

declare(strict_types=1);
use Symfony\Component\Finder\Finder;

// Prompt 04 task 7 (RPT-13, §17.4): all exports go through App\Support\Reporting\ReportOutput, so every export
// passes the mandatory OutputFilter steps (D-59 suppression from Prompt 34) and is audited.

arch('PDF and XLSX libraries are used only by the report writers')
    ->expect(['Dompdf', 'OpenSpout', 'PhpOffice', 'Barryvdh', 'Spatie\Browsershot', 'Maatwebsite', 'Mpdf', 'TCPDF'])
    ->toOnlyBeUsedIn('App\Support\Reporting\Writers');

arch('report writers are used only inside the reporting service')
    ->expect('App\Support\Reporting\Writers')
    ->toOnlyBeUsedIn('App\Support\Reporting');

test('no CSV writing outside the reporting service', function () {
    $root = dirname(__DIR__, 2);
    $violations = [];

    foreach (Finder::create()->files()->name('*.php')->in($root.'/app')->notPath('Support/Reporting') as $file) {
        if (preg_match('/\bfputcsv\s*\(|->\s*fputcsv\s*\(|text\/csv|League\\\\Csv/i', $file->getContents()) === 1) {
            $violations[] = $file->getRelativePathname();
        }
    }

    expect($violations)->toBe([]);
});
