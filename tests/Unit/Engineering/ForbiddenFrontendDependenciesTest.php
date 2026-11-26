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

    foreach (DEPENDENCY_SECTIONS as $section) {
        $packages = $manifest[$section] ?? [];
        $names = array_is_list($packages) ? $packages : array_keys($packages);

        foreach ($names as $name) {
            $lower = strtolower((string) $name);
            $isScoped = array_filter(FORBIDDEN_FRONTEND_SCOPES, fn (string $scope) => str_starts_with($lower, $scope)) !== [];

            if (in_array($lower, FORBIDDEN_FRONTEND_PACKAGES, true) || $isScoped) {
                $found[] = "{$section}: {$name}";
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
