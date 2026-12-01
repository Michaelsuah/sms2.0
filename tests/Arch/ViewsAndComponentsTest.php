<?php

declare(strict_types=1);

use App\Livewire\Ui\DataTable;
use Livewire\Attributes\Url;
use Symfony\Component\Finder\Finder;

// Prompt 09 §10 and §11: views never query the database (dashboard widgets read through tenant-scoped services),
// components never make authorization decisions (they receive pre-authorized data), and no inline event handlers
// are written outside Alpine directives (CSP-friendly).

/** @return array<string, string> relative path => contents */
function bladeFiles(string ...$dirs): array
{
    $files = [];
    foreach ($dirs as $dir) {
        foreach (Finder::create()->files()->name('*.blade.php')->in(resource_path($dir)) as $file) {
            $files[$dir.'/'.$file->getRelativePathname()] = $file->getContents();
        }
    }

    return $files;
}

test('no view queries the database directly', function () {
    $patterns = ['/\bDB::/', '/::query\(/', '/::where\w*\(/', '/::find(OrFail)?\(/', '/::all\(\)/', '/->get\(\)/', '/::count\(/', '/Schema::/', '/\bnew\s+\\\\?App\\\\Modules\\\\[\w\\\\]+\\\\Models\\\\/'];
    $violations = [];
    foreach (bladeFiles('views') as $path => $source) {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $source) === 1) {
                $violations[] = "{$path} matches {$pattern}";
            }
        }
    }

    expect(count(bladeFiles('views')))->toBeGreaterThan(50)->and($violations)->toBe([]);
});

test('x-alt components make no authorization decisions', function () {
    $patterns = ['/@can\b/', '/@cannot\b/', '/@auth\b/', '/\bauth\(/', '/Gate::/', '/->can\(/', '/Permissions/', '/FeatureGate/', '/@role\b/'];
    $violations = [];
    foreach (bladeFiles('views/components/alt') as $path => $source) {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $source) === 1) {
                $violations[] = "{$path} matches {$pattern}";
            }
        }
    }
    foreach (Finder::create()->files()->name('*.php')->in(app_path('View/Components')) as $file) {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $file->getContents()) === 1) {
                $violations[] = 'app/View/Components/'.$file->getRelativePathname()." matches {$pattern}";
            }
        }
    }

    expect($violations)->toBe([]);
});

test('no inline event handlers or javascript: URLs in views (Alpine directives only)', function () {
    $violations = [];
    foreach (bladeFiles('views') as $path => $source) {
        // Any HTML attribute named on<event> (Alpine uses x-on: or @, which never match), and javascript: URLs.
        if (preg_match('/<[a-z][^>]*\son[a-z]+\s*=/is', $source) === 1 || stripos($source, 'javascript:') !== false) {
            $violations[] = $path;
        }
        // Inline <script> blocks only in the self-contained device page (Prompt 06, P09-F7 notes it for the CSP work).
        if (preg_match('/<script(?![^>]*\bsrc=)[^>]*>/i', $source) === 1 && $path !== 'views/identity/device-refused.blade.php') {
            $violations[] = $path.' (inline script)';
        }
    }

    expect($violations)->toBe([]);
});

test('icons come only from the one Lucide component (D-64)', function () {
    $violations = [];
    foreach (bladeFiles('views') as $path => $source) {
        if (preg_match('/(heroicon|fa-[a-z]|font-?awesome|material-icons|bi-[a-z])/i', $source) === 1) {
            $violations[] = $path;
        }
    }

    expect($violations)->toBe([]);
});

test('the inline-handler check really catches handlers (self-test)', function () {
    foreach (['<button onclick="x()">', "<a\n  onmouseover='y'>", '<form class="a" onsubmit="return false">'] as $bad) {
        expect(preg_match('/<[a-z][^>]*\\son[a-z]+\\s*=/is', $bad))->toBe(1, $bad);
    }
    expect(preg_match('/<[a-z][^>]*\\son[a-z]+\\s*=/is', '<button x-on:click="go" @click="go" data-on="1">'))->toBe(0);
});

test('every DataTable keeps the search out of the URL (no #[Url], no queryString) (SEC9-11)', function () {
    $violations = [];
    foreach ([app_path('Livewire') => 'App\\Livewire', app_path('Modules') => 'App\\Modules'] as $dir => $namespace) {
        foreach (Finder::create()->files()->name('*.php')->in($dir) as $file) {
            $class = $namespace.'\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (! class_exists($class) || ! is_subclass_of($class, DataTable::class)) {
                continue;
            }
            $reflection = new ReflectionClass($class);
            foreach ($reflection->getProperties() as $property) {
                if ($property->getAttributes(Url::class) !== []) {
                    $violations[] = "{$class}::\${$property->getName()} has #[Url]";
                }
            }
            if ($reflection->hasProperty('queryString') || $reflection->hasMethod('queryString')) {
                $violations[] = "{$class} defines queryString";
            }
        }
    }

    expect($violations)->toBe([]);
});
