<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// Prompt 04 task 5 (CLAUDE.md rule 5, §10.6.2): no float anywhere in the money code.

/** @return list<string> */
function floatUsesIn(string $source): array
{
    $found = [];
    $tokens = array_values(array_filter(PhpToken::tokenize($source), fn (PhpToken $t) => ! $t->isIgnorable()));
    foreach ($tokens as $i => $token) {
        $text = strtolower($token->text);
        // A method call such as BcMath\Number::round() is exact decimal arithmetic, not the float function.
        $isMember = ($tokens[$i - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]) ?? false;
        if ($token->is(T_DOUBLE_CAST)
            || ($token->is(T_STRING) && ! $isMember && in_array($text, ['float', 'double', 'floatval', 'doubleval', 'round', 'floor', 'ceil', 'number_format', 'fdiv'], true))
            || $token->is(T_DNUMBER)) {
            $found[] = "{$token->text} on line {$token->line}";
        }
    }

    return $found;
}

test('the scan finds floats', function (string $code) {
    expect(floatUsesIn("<?php {$code}"))->not->toBe([]);
})->with(['function f(float $x) {}', 'function f(): float {}', '$a = (float) $b;', '$a = 0.1;', '$a = round($b, 2);', '$a = floatval($b);', '$a = number_format($b);']);

test('app/Support/Money uses no float type, cast, literal or float function', function () {
    $violations = [];
    foreach (Finder::create()->files()->name('*.php')->in(dirname(__DIR__, 2).'/app/Support/Money') as $file) {
        foreach (floatUsesIn($file->getContents()) as $hit) {
            $violations[] = "{$file->getFilename()}: {$hit}";
        }
    }

    expect($violations)->toBe([]);
});

arch('Money and ExchangeRate are immutable value objects')
    ->expect(['App\Support\Money\Money', 'App\Support\Money\ExchangeRate', 'App\Support\Money\Currency', 'App\Support\Money\MonetaryAmounts'])
    ->toBeReadonly()
    ->toBeFinal();
