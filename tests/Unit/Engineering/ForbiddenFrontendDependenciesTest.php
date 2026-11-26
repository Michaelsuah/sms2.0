<?php

declare(strict_types=1);

// D-06 (§30): Blade + Livewire + Tailwind + the Alpine.js bundled with Livewire. A separate Alpine, Bootstrap,
// jQuery, React, Vue or Inertia package is refused in every dependency section of package.json and the lockfile.

const FORBIDDEN_FRONTEND_PACKAGES = ['alpinejs', 'bootstrap', 'jquery', 'react', 'vue'];
const FORBIDDEN_FRONTEND_SCOPES = ['@inertiajs/'];
const DEPENDENCY_SECTIONS = ['dependencies', 'devDependencies', 'optionalDependencies', 'peerDependencies', 'bundleDependencies', 'bundledDependencies'];

/**
 * @param  array<string, mixed>  $manifest
 * @return list<string>
 */
function forbiddenFrontendDependencies(array $manifest): array
{
    $found = [];

    $isForbidden = function (string $name): bool {
        $lower = strtolower($name);

        return in_array($lower, FORBIDDEN_FRONTEND_PACKAGES, true)
            || array_filter(FORBIDDEN_FRONTEND_SCOPES, fn (string $scope) => str_starts_with($lower, $scope)) !== [];
    };

    foreach (DEPENDENCY_SECTIONS as $section) {
        $packages = $manifest[$section] ?? [];
        // bundleDependencies may be `true` (bundle everything listed elsewhere): nothing new to check.
        if (! is_array($packages)) {
            continue;
        }
        $entries = array_is_list($packages) ? array_fill_keys($packages, '') : $packages;

        foreach ($entries as $name => $spec) {
            // npm aliases install another package under a new name: "jq": "npm:jquery@^3" (code review S-4).
            $alias = is_string($spec) && preg_match('/^npm:((?:@[^\/@]+\/)?[^@]+)/i', $spec, $m) ? $m[1] : null;

            if ($isForbidden((string) $name)) {
                $found[] = "{$section}: {$name}";
            } elseif ($alias !== null && $isForbidden($alias)) {
                $found[] = "{$section}: {$name} (alias of {$alias})";
            }
        }
    }

    return $found;
}

/** @return array<string, mixed> */
function readJsonFile(string $relativePath): array
{
    return json_decode((string) file_get_contents(dirname(__DIR__, 3).'/'.$relativePath), true, flags: JSON_THROW_ON_ERROR);
}

test('the check refuses each forbidden package in each dependency section', function (string $section, string $package) {
    expect(forbiddenFrontendDependencies([$section => [$package => '^1.0']]))->toBe(["{$section}: {$package}"]);
})->with(DEPENDENCY_SECTIONS)->with([...FORBIDDEN_FRONTEND_PACKAGES, '@inertiajs/vue3', '@inertiajs/react', 'jQuery']);

test('the check refuses forbidden packages installed under an npm alias', function (string $spec, string $target) {
    expect(forbiddenFrontendDependencies(['dependencies' => ['harmless-name' => $spec]]))
        ->toBe(["dependencies: harmless-name (alias of {$target})"]);
})->with([
    ['npm:jquery@^3.7.1', 'jquery'],
    ['npm:@inertiajs/vue3@2', '@inertiajs/vue3'],
    ['NPM:Vue@3', 'Vue'],
]);

test('the check accepts bundleDependencies: true', function () {
    expect(forbiddenFrontendDependencies(['bundleDependencies' => true, 'dependencies' => ['vite' => '^8']]))->toBe([]);
});

test('the check allows the D-06 stack and look-alike names', function () {
    expect(forbiddenFrontendDependencies([
        'dependencies' => ['tailwindcss' => '^4', 'react-like' => '1', 'vue-tsc-free' => '1'],
        'devDependencies' => ['vite' => '^8', 'laravel-vite-plugin' => '^3', '@playwright/test' => '1', 'bootstrap-icons' => '1'],
        'bundleDependencies' => ['vite'],
    ]))->toBe([]);
});

test('package.json has no forbidden frontend dependency (D-06)', function () {
    expect(forbiddenFrontendDependencies(readJsonFile('package.json')))->toBe([]);
});

test('package-lock.json declares no forbidden frontend dependency at its root (D-06)', function () {
    expect(forbiddenFrontendDependencies(readJsonFile('package-lock.json')['packages'][''] ?? []))->toBe([]);
});
