<?php

use Symfony\Component\Finder\Finder;

/**
 * Debugging calls in a PHP source string. A token scan is used because Pest arch expectations miss two cases:
 * an array with ->not->toBeUsedIn() fails only when every function is used, and functions that are not
 * installed (ray) are ignored.
 *
 * @return list<string>
 */
function debugCallsIn(string $source): array
{
    $tokens = array_values(array_filter(
        PhpToken::tokenize($source),
        fn (PhpToken $token) => ! $token->isIgnorable(),
    ));
    $found = [];

    foreach ($tokens as $i => $token) {
        $name = strtolower(preg_replace('/^(namespace)?\\\\/i', '', $token->text));
        $previous = $tokens[$i - 1] ?? null;
        $isImport = $previous?->is(T_FUNCTION) && ($tokens[$i - 2] ?? null)?->is(T_USE);
        $isCall = ($tokens[$i + 1] ?? null)?->is('(') && ! $previous?->is([T_FUNCTION, T_NEW]);

        if (in_array($name, ['dd', 'dump', 'ray'], true)
            && $token->is([T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE])
            && ($isCall || $isImport)) {
            $found[] = "{$name} on line {$token->line}";
        }
    }

    return $found;
}

test('the scan recognises debugging calls', function (string $code) {
    expect(debugCallsIn("<?php {$code}"))->not->toBe([]);
})->with(['dd(1);', '\dd(1);', 'dump($x);', 'ray($x)->red();', '$query->dd();', 'Collection::make()->dump();', 'namespace\dd(1);', 'use function dd as x;']);

test('the scan ignores other code', function (string $code) {
    expect(debugCallsIn("<?php {$code}"))->toBe([]);
})->with(['array_map(fn () => 1, []);', '$x = "dd(1)";', '// dd(1)', 'class A { function dump() {} }', '$ray = 1;']);

test('application code contains no debugging calls', function () {
    $violations = [];

    foreach (Finder::create()->files()->name('*.php')->in(dirname(__DIR__, 2).'/app') as $file) {
        foreach (debugCallsIn($file->getContents()) as $call) {
            $violations[] = "{$file->getRelativePathname()}: {$call}";
        }
    }

    expect($violations)->toBe([]);
});

arch('application classes never use dd')->expect('App')->not->toUse('dd');
arch('application classes never use dump')->expect('App')->not->toUse('dump');
