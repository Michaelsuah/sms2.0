<?php

declare(strict_types=1);

use App\Support\Errors\ErrorReferences;

test('one exception keeps one reference; different exceptions get different ones', function () {
    $refs = new ErrorReferences;
    $a = new RuntimeException('a');

    expect($refs->for($a))->toBe($refs->for($a))
        ->and($refs->for($a))->not->toBe($refs->for(new RuntimeException('b')))
        ->and(ErrorReferences::isValid($refs->for($a)))->toBeTrue();
});

test('references avoid look-alike characters', function () {
    for ($i = 0; $i < 200; $i++) {
        expect(ErrorReferences::generate())->toMatch('/^ERR-[2-9A-HJKMNP-Z]{10}$/');
    }
});
