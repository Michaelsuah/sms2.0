<?php

declare(strict_types=1);

use App\Modules\Registry\Actions\RegistryAuthority;
use Symfony\Component\Finder\Finder;

// Prompt 10 review (C10-2, S10-2): a console registry actor skips the permission check, so it may be built only by the
// registry's own artisan commands (and tests). Every other path must act as a signed-in platform administrator.

test('RegistryActor::console( is used only in app/Modules/Registry/Console', function () {
    $root = dirname(__DIR__, 2);
    $found = [];

    foreach (Finder::create()->files()->name('*.php')->in($root.'/app') as $file) {
        if (str_contains($file->getContents(), 'RegistryActor::console(')) {
            $found[] = str_replace($root.'/', '', $file->getPathname());
        }
    }

    expect($found)->not->toBeEmpty() // positive control: the import command uses it
        ->and(array_values(array_filter($found, fn (string $f) => ! str_starts_with($f, 'app/Modules/Registry/Console/'))))->toBe([]);
});

test('only the county import is an allow-listed console command', function () {
    expect(RegistryAuthority::CONSOLE_COMMANDS)->toBe(['registries:import-counties']);
});
