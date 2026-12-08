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

// P07-F5 (architecture review R-2), Prompt 14: now that real repositories exist, EVERY public method of a
// GeoScopedRepository that can return rows applies the scope itself, or calls a method of the same class that does.
// Methods that never touch rows (the scope hash for cache keys) are named here explicitly.
test('every public query method of a GeoScopedRepository applies the scope', function () {
    $root = dirname(__DIR__, 2);
    $noRows = ['scopeHash'];
    $checked = 0;
    $missing = [];

    foreach (governanceRepositoryFiles($root.'/app/Modules', $root.'/tests/Fixtures/Authorization') as $path => $code) {
        if (! preg_match('/namespace ([^;]+);/', $code, $ns) || ! preg_match('/(?:final |abstract )?class (\w+) extends GeoScopedRepository/', $code, $cls)) {
            continue;
        }
        $class = new ReflectionClass($ns[1].'\\'.$cls[1]);
        $lines = file($path);
        $body = fn (ReflectionMethod $m) => implode('', array_slice($lines, $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
        $scoping = [];
        foreach ($class->getMethods() as $m) {
            if ($m->getDeclaringClass()->getName() === $class->getName() && str_contains($body($m), '->scoped(')) {
                $scoping[] = $m->getName();
            }
        }
        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
            if ($m->getDeclaringClass()->getName() !== $class->getName() || $m->isConstructor() || in_array($m->getName(), $noRows, true)) {
                continue;
            }
            $checked++;
            $text = $body($m);
            $viaOwn = collect($scoping)->contains(fn (string $name) => str_contains($text, '$this->'.$name.'('));
            if (! str_contains($text, '->scoped(') && ! $viaOwn) {
                $missing[] = $class->getName().'::'.$m->getName();
            }
        }
    }

    expect($checked)->toBeGreaterThanOrEqual(4)->and($missing)->toBe([]);
});
