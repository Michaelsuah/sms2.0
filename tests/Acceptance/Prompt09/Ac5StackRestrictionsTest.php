<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// AC5: no Bootstrap, jQuery, second Alpine, React or Vue (D-06, §30.1, UI-01). The dependency check of Prompt 03
// (tests/Unit/Engineering/ForbiddenFrontendDependenciesTest.php, CI job "Forbidden frontend dependencies") covers
// package.json and the lockfile; this test adds the source: no script imports them and no CDN script tag exists.

test('AC5: package.json and the lockfile contain none of the forbidden packages', function () {
    $lock = json_decode((string) file_get_contents(base_path('package-lock.json')), true, flags: JSON_THROW_ON_ERROR);
    $installed = array_map(fn ($p) => basename($p), array_keys($lock['packages'] ?? []));
    foreach (['jquery', 'bootstrap', 'alpinejs', 'react', 'vue', 'toastr'] as $forbidden) {
        expect($installed)->not->toContain($forbidden);
    }
});

test('AC5: no script imports a second Alpine, jQuery, React or Vue, and no page loads a CDN script', function () {
    foreach (Finder::create()->files()->name('*.js')->in(resource_path('js')) as $file) {
        expect($file->getContents())->not->toMatch('/from\s+[\'"](alpinejs|jquery|react|vue|bootstrap)[\'"]|import\([\'"](alpinejs|jquery|react|vue)[\'"]\)/', $file->getRelativePathname());
    }
    foreach (Finder::create()->files()->name('*.blade.php')->in(resource_path('views')) as $file) {
        expect($file->getContents())->not->toMatch('/<script[^>]+src=["\']https?:/i', $file->getRelativePathname());
    }
});

test('AC5: Alpine comes from Livewire only, and icons from Lucide only', function () {
    $app = (string) file_get_contents(resource_path('js/app.js'));
    $package = json_decode((string) file_get_contents(base_path('package.json')), true, flags: JSON_THROW_ON_ERROR);
    expect($app)->toContain('Alpine is provided by Livewire')
        ->and(array_keys([...$package['dependencies'], ...$package['devDependencies']]))->toContain('lucide-static')
        ->and(collect(array_keys([...$package['dependencies'], ...$package['devDependencies']]))->filter(fn ($p) => preg_match('/icon|fontawesome|heroicons/i', $p) && $p !== 'lucide-static')->all())->toBe([]);
});
