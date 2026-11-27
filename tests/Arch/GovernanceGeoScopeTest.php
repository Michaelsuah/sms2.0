<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// Prompt 07 task 4 (§16.4, AUZ-04): every governance repository applies the geographic scope. A class under a
// Governance namespace, or extending GeoScopedRepository, must call ->withinGeoScope( or ->scoped(. Prompts 14 and 34
// add the real repositories; the fixture is the positive control.

function governanceRepositoryFiles(string ...$dirs): array
{
    $files = [];

    foreach (Finder::create()->files()->name('*.php')->in($dirs) as $file) {
        $code = $file->getContents();

        if (str_contains($file->getPathname(), '/Governance/') || str_contains($code, 'extends GeoScopedRepository')) {
            $files[$file->getPathname()] = $code;
        }
    }

    return $files;
}

test('the scan finds governance repositories (positive control)', function () {
    expect(governanceRepositoryFiles(dirname(__DIR__).'/Fixtures/Authorization'))->not->toBeEmpty();
});

test('every governance repository applies the geographic scope', function () {
    $root = dirname(__DIR__, 2);

    foreach (governanceRepositoryFiles($root.'/app/Modules', $root.'/tests/Fixtures/Authorization') as $path => $code) {
        expect(str_contains($code, '->withinGeoScope(') || str_contains($code, '->scoped('))->toBeTrue("{$path} must apply withinGeoScope");
    }
});

test('the scope filter itself fails closed', function () {
    $code = (string) file_get_contents(dirname(__DIR__, 2).'/app/Modules/Authorization/Geo/GeoScope.php');

    expect($code)->toContain("whereRaw('1 = 0')");
});
