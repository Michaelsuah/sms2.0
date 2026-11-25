<?php

use Composer\InstalledVersions;

// Prompt 00 AC4, UI-01, D-06.

test('AC4: Livewire 4 is installed', function () {
    expect(InstalledVersions::getVersion('livewire/livewire'))->toStartWith('4.');
});

test('AC4: no standalone Alpine, Bootstrap or jQuery package is installed', function () {
    $lock = json_decode(file_get_contents(base_path('package-lock.json')), true, flags: JSON_THROW_ON_ERROR);
    $installed = array_map(
        fn (string $path) => preg_replace('#^.*node_modules/#', '', $path),
        array_keys($lock['packages']),
    );

    expect($installed)->toContain('tailwindcss', 'vite')
        ->and(array_intersect($installed, ['alpinejs', 'bootstrap', 'jquery', 'react', 'vue']))->toBe([]);
});

test('AC4: Livewire bundles Alpine in its own script', function () {
    // Alpine's own object carries its 3.x version next to its mutation API, so this is Alpine, not just its name.
    expect(file_get_contents(base_path('vendor/livewire/livewire/dist/livewire.js')))
        ->toMatch('/version: "3\.\d+\.\d+",\s+flushAndStopDeferringMutations,/');
});
