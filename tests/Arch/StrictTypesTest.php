<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// Prompt 03 task 2: strict types in every new PHP file. Files that predate Prompt 03 are listed in
// strict-types-baseline.txt; that list may only shrink (an entry that gains strict types must be removed).

const STRICT_TYPES_DIRECTORIES = ['app', 'bootstrap', 'config', 'database', 'routes', 'tests'];

function declaresStrictTypes(string $source): bool
{
    $tokens = array_values(array_filter(
        PhpToken::tokenize($source),
        fn (PhpToken $token) => ! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG]),
    ));
    $text = implode('', array_map(fn (PhpToken $token) => strtolower($token->text), array_slice($tokens, 0, 7)));

    return $text === 'declare(strict_types=1);';
}

/** @return list<string> */
function strictTypesBaseline(): array
{
    $lines = file(__DIR__.'/strict-types-baseline.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    return array_values(array_filter($lines, fn (string $line) => ! str_starts_with($line, '#')));
}

test('the scan recognises strict types', function (string $source) {
    expect(declaresStrictTypes($source))->toBeTrue();
})->with([
    "<?php\n\ndeclare(strict_types=1);\n",
    "<?php\n/** Doc. */\ndeclare( strict_types = 1 );\nnamespace A;",
    "<?php // comment\nDECLARE(STRICT_TYPES=1);",
]);

test('the scan rejects files without strict types', function (string $source) {
    expect(declaresStrictTypes($source))->toBeFalse();
})->with([
    "<?php\n\nnamespace App;\n",
    "<?php\n\ndeclare(strict_types=0);\n",
    "<?php\n\nnamespace App;\ndeclare(strict_types=1);\n",
    "<?php\n// declare(strict_types=1);\n",
    "<?php\n\ndeclare(ticks=1);\n",
]);

test('every PHP file outside the baseline declares strict types', function () {
    $root = dirname(__DIR__, 2);
    $baseline = strictTypesBaseline();
    $violations = [];

    $files = Finder::create()->files()->name('*.php')->exclude('cache')
        ->in(array_map(fn (string $dir) => "{$root}/{$dir}", STRICT_TYPES_DIRECTORIES));

    foreach ($files as $file) {
        $path = substr($file->getPathname(), strlen($root) + 1);
        if (! in_array($path, $baseline, true) && ! declaresStrictTypes($file->getContents())) {
            $violations[] = $path;
        }
    }

    expect($violations)->toBe([]);
});

test('the baseline only lists existing files that still lack strict types', function () {
    $root = dirname(__DIR__, 2);
    $stale = array_filter(
        strictTypesBaseline(),
        fn (string $path) => ! is_file("{$root}/{$path}") || declaresStrictTypes((string) file_get_contents("{$root}/{$path}")),
    );

    expect(array_values($stale))->toBe([]);
});

// The 32 files that lacked strict types when Prompt 03 started. The baseline may drop entries but never add one
// (code review S-1): a new file must declare strict types instead of joining the baseline.
const STRICT_TYPES_FROZEN_BASELINE = [
    'app/Http/Controllers/Controller.php',
    'app/Models/User.php',
    'app/Providers/AppServiceProvider.php',
    'bootstrap/app.php',
    'bootstrap/providers.php',
    'config/app.php',
    'config/auth.php',
    'config/cache.php',
    'config/database.php',
    'config/filesystems.php',
    'config/logging.php',
    'config/mail.php',
    'config/queue.php',
    'config/services.php',
    'config/session.php',
    'database/factories/UserFactory.php',
    'database/migrations/0001_01_01_000000_create_users_table.php',
    'database/migrations/0001_01_01_000001_create_cache_table.php',
    'database/migrations/0001_01_01_000002_create_jobs_table.php',
    'database/seeders/DatabaseSeeder.php',
    'routes/console.php',
    'routes/web.php',
    'tests/Acceptance/Prompt00/Ac2HealthAndWelcomeTest.php',
    'tests/Acceptance/Prompt00/Ac4FrontendStackTest.php',
    'tests/Acceptance/Prompt00/Ac5DatabasesTest.php',
    'tests/Acceptance/Prompt00/Ac6ProtectedFilesTest.php',
    'tests/Arch/DebugFunctionsTest.php',
    'tests/Feature/Smoke/EnvironmentTest.php',
    'tests/Fixtures/RecordsThatItRan.php',
    'tests/TestCase.php',
    'tests/Unit/Planning/ArchitectureDocumentIntegrityTest.php',
    'tests/Unit/RuntimeVersionTest.php',
];

test('the baseline never gains an entry', function () {
    expect(array_values(array_diff(strictTypesBaseline(), STRICT_TYPES_FROZEN_BASELINE)))->toBe([]);
});
