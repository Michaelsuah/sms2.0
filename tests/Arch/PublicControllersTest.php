<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// Prompt 04 task 8 (PUB-05, PUB-08, §15.10): public pages read only from the publication store. A public
// controller (app/Http/Controllers/Public or app/Modules/*/Http/Controllers/Public) may depend only on the
// PublicationReader and its read-only value, plus HTTP/view plumbing. No models, no DB, no other services.

const P04_PUBLIC_ALLOWED_PREFIXES = [
    'App\Support\Publication\PublicationReader',
    'App\Support\Publication\PublishedItem',
    'App\Http\Controllers\Controller',
    'Illuminate\Http\\',
    'Illuminate\Routing\Controller',
    'Illuminate\View\\',
    'Illuminate\Contracts\View\\',
    'Symfony\Component\HttpFoundation\\',
];

/** @return list<string> */
function forbiddenPublicDependencies(string $source): array
{
    $found = [];
    $tokens = PhpToken::tokenize($source);

    foreach ($tokens as $i => $token) {
        if ($token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
            $name = ltrim($token->text, '\\');
            $previous = null;
            for ($j = $i - 1; $j >= 0 && $tokens[$j]->isIgnorable(); $j--);
            $previous = $tokens[$j] ?? null;
            if ($previous?->is(T_NAMESPACE)) {
                continue;
            }
            $allowed = false;
            foreach (P04_PUBLIC_ALLOWED_PREFIXES as $prefix) {
                if ($name === rtrim($prefix, '\\') || str_starts_with($name, $prefix)) {
                    $allowed = true;
                }
            }
            if (! $allowed) {
                $found[] = "{$name} on line {$token->line}";
            }
        }
        // Facades and helpers that reach data or services without an import.
        $next = null;
        for ($k = $i + 1; isset($tokens[$k]) && $tokens[$k]->isIgnorable(); $k++);
        $next = $tokens[$k] ?? null;
        if ($token->is(T_STRING) && in_array($token->text, ['DB', 'Schema', 'Storage', 'Cache', 'App', 'Auth'], true)
            && $next?->is(T_DOUBLE_COLON)) {
            $found[] = "{$token->text}:: on line {$token->line}";
        }
        if ($token->is(T_STRING) && in_array(strtolower($token->text), ['app', 'resolve', 'cache', 'storage_path', 'auth'], true)
            && $next?->is('(')) {
            $found[] = "{$token->text}() on line {$token->line}";
        }
    }

    return $found;
}

test('the scan finds models, DB access and services in a public controller', function (string $code) {
    expect(forbiddenPublicDependencies("<?php namespace App\\Http\\Controllers\\Public; {$code}"))->not->toBe([]);
})->with([
    'use App\Modules\Students\Models\Student;',
    'use Illuminate\Support\Facades\DB;',
    'DB::table("students")->get();',
    'use App\Support\Publication\Publication;',
    'use App\Support\Publication\Publisher;',
    'function x(\App\Support\Files\FileStore $s) {}',
    'app("db")->table("students")->get();',
    'resolve(\App\Support\Files\FileStore::class);',
    'cache()->get("x");',
]);

test('the scan allows the publication reader and HTTP plumbing', function () {
    $code = '<?php namespace App\Http\Controllers\Public; use App\Support\Publication\PublicationReader; '
        .'use App\Support\Publication\PublishedItem; use Illuminate\Http\Request; use Illuminate\Contracts\View\View; '
        .'final class SchoolPage { public function __invoke(Request $r, PublicationReader $p): View { return view("x"); } }';

    expect(forbiddenPublicDependencies($code))->toBe([]);
});

test('public controllers use only the PublicationReader', function () {
    $root = dirname(__DIR__, 2);
    $dirs = array_filter([
        $root.'/app/Http/Controllers/Public',
        ...glob($root.'/app/Modules/*/Http/Controllers/Public', GLOB_ONLYDIR) ?: [],
    ], 'is_dir');
    $violations = [];

    if ($dirs !== []) {
        foreach (Finder::create()->files()->name('*.php')->in($dirs) as $file) {
            foreach (forbiddenPublicDependencies($file->getContents()) as $hit) {
                $violations[] = "{$file->getRealPath()}: {$hit}";
            }
        }
    }

    expect($violations)->toBe([]);
});

arch('the publication reader has no write methods')
    ->expect('App\Support\Publication\PublicationReader')
    ->not->toHaveMethods(['publish', 'unpublish', 'save', 'create', 'update', 'delete']);
