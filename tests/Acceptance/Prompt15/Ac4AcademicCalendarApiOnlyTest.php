<?php

declare(strict_types=1);

// AC4 (ACS-06; §9.11.6): the AcademicCalendar API is the only way other modules reach the structure, and no code
// assumes a fixed period identifier such as "semester_1" or PERIOD_1. Static scan of app/ and routes/ with negative
// controls proving each rule would catch a violation.

/** @return array<string, string> path => contents of every PHP file under $dirs */
function p15Sources(array $dirs): array
{
    $files = [];
    foreach ($dirs as $dir) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir), FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() === 'php') {
                $files[substr($file->getPathname(), strlen(base_path()) + 1)] = (string) file_get_contents($file->getPathname());
            }
        }
    }

    return $files;
}

/** Lines that reach into the module from outside without going through Api\. */
function p15InternalUse(string $source): array
{
    preg_match_all('/App\\\\Modules\\\\AcademicCalendar\\\\(?!Api\\\\)[A-Za-z\\\\{]+/', $source, $m);

    // A grouped import (use App\Modules\AcademicCalendar\{...}) is refused as a whole: write one import per Api class.
    return $m[0];
}

/** Tables owned by the module, named in code outside it. */
function p15TableUse(string $source): array
{
    preg_match_all("/['\"](academic_years|academic_structures|academic_structure_levels|structure_levels|structure_nodes|final_examinations|curriculum_versions|curriculum_subjects|structure_correction_requests|academic_levels)['\"]/", $source, $m);

    return $m[1];
}

/** Fixed period identifiers: 'semester_1', "period1", 'term-2', PERIOD_1, SEMESTER_2 … */
function p15FixedIds(string $source): array
{
    preg_match_all("/['\"](?:semester|period|term|quarter|marking_period)[_\\-]?\\d+['\"]|\\b(?:SEMESTER|PERIOD|TERM|QUARTER)_\\d+\\b/i", $source, $m);

    return $m[0];
}

test('code outside the module uses only App\\Modules\\AcademicCalendar\\Api and never its tables', function () {
    $offenders = [];
    foreach (p15Sources(['app', 'routes', 'config', 'database']) as $path => $source) {
        // Exempt: the module itself; its own route file (registers its pages); its own tenant migration; and the two
        // configuration registries that wire it in (config/alt.php: provider and provisioning hook; data
        // classification: one entry per table). Table names built at run time cannot be found by a static scan.
        $exempt = ['routes/academic.php', 'config/alt.php', 'config/data_classification.php',
            'database/migrations/tenant/2026_12_08_100001_create_academic_calendar_tables.php'];
        if (str_starts_with($path, 'app/Modules/AcademicCalendar/') || in_array($path, $exempt, true)) {
            continue;
        }
        foreach ([...p15InternalUse($source), ...p15TableUse($source)] as $hit) {
            $offenders[] = "{$path}: {$hit}";
        }
    }

    expect($offenders)->toBe([]);
});

test('no code assumes a fixed period identifier', function () {
    $offenders = [];
    foreach (p15Sources(['app', 'routes', 'resources/views']) as $path => $source) {
        foreach (p15FixedIds($source) as $hit) {
            $offenders[] = "{$path}: {$hit}";
        }
    }

    expect($offenders)->toBe([]);
});

test('negative controls: each rule catches a violation', function () {
    expect(p15InternalUse('use App\Modules\AcademicCalendar\Models\StructureNode;'))->toBe(['App\Modules\AcademicCalendar\Models\StructureNode'])
        ->and(p15InternalUse('use App\Modules\AcademicCalendar\Api\AcademicCalendar;'))->toBe([])
        ->and(p15InternalUse('use App\Modules\AcademicCalendar\{Api\NodeRef, Models\StructureNode};'))->toBe(['App\Modules\AcademicCalendar\{Api\NodeRef'])
        ->and(p15TableUse("DB::table('structure_nodes')"))->toBe(['structure_nodes'])
        ->and(p15FixedIds("\$grades->where('period', 'semester_1')"))->toBe(["'semester_1'"])
        ->and(p15FixedIds('const PERIOD_1 = 1;'))->toBe(['PERIOD_1'])
        ->and(p15FixedIds("'period-3'"))->toBe(["'period-3'"])
        ->and(p15FixedIds("'semester_periods'"))->toBe([]);
});
