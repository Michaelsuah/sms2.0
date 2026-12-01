<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Authorization\Support\MatrixRunner;
use Tests\Fixtures\Identity\Identities;

// Prompt 07 task 10 / AC6 (§16.3, §33.6): role × route → expected status, for 100% of the routes. Data in matrix.php.

uses(RefreshDatabase::class);

function permissionMatrix(): array
{
    return require __DIR__.'/matrix.php';
}

test('the matrix lists every route of the application, and nothing else', function () {
    $routes = array_keys(MatrixRunner::routes());
    $matrix = array_keys(permissionMatrix());

    expect(count($routes))->toBeGreaterThan(50)
        ->and(array_values(array_diff($routes, $matrix)))->toBe([], 'Routes missing from tests/Authorization/matrix.php')
        ->and(array_values(array_diff($matrix, $routes)))->toBe([], 'Matrix entries for routes that no longer exist');
});

test('every cell of the matrix has an expected status', function () {
    foreach (permissionMatrix() as $route => $expect) {
        foreach (array_keys(MatrixRunner::roles()) as $label) {
            expect(MatrixRunner::expected($expect, $label))->toBeInt("{$route} × {$label}");
        }
    }
});

test('every role reaches exactly what the matrix says', function (string $label) {
    [$bucket, $key] = MatrixRunner::roles()[$label];
    $school = in_array($bucket, ['school', 'student', 'parent'], true) ? Identities::school('mx') : null;
    MatrixRunner::signIn($bucket, $key, $school);

    $own = MatrixRunner::guardOf($bucket)?->route('logout');
    $routes = MatrixRunner::routes();
    // The identity's own sign-out ends the session, so it is sent last.
    uksort($routes, fn ($a, $b) => ($a === $own) <=> ($b === $own) ?: strcmp($a, $b));

    $matrix = permissionMatrix();
    $wrong = [];

    foreach ($routes as $name => $route) {
        $expected = MatrixRunner::expected($matrix[$name], $label);
        $actual = MatrixRunner::status($this, $route);

        if ($actual !== $expected) {
            $wrong[] = "{$name}: expected {$expected}, got {$actual}";
        }
    }

    expect($wrong)->toBe([]);
})->with(array_keys(MatrixRunner::roles()));
