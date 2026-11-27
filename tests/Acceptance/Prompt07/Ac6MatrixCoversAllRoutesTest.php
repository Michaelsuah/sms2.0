<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Tests\Authorization\Support\MatrixRunner;

// AC6 (Prompt 07 task 10): the permission matrix covers all routes and FAILS on unlisted routes. The matrix cells
// themselves are checked by tests/Authorization/PermissionMatrixTest.php (group "authorization").

function matrixGaps(): array
{
    $matrix = require base_path('tests/Authorization/matrix.php');

    return array_values(array_diff(array_keys(MatrixRunner::routes()), array_keys($matrix)));
}

test('AC6: today every route of the application is in the matrix', function () {
    expect(count(MatrixRunner::routes()))->toBeGreaterThan(50)
        ->and(matrixGaps())->toBe([]);
});

test('AC6: a new named route that is not in the matrix is reported', function () {
    Route::middleware('web')->get('/school/p07-unlisted', fn () => 'x')->name('school.p07_unlisted');
    Route::getRoutes()->refreshNameLookups();

    expect(matrixGaps())->toBe(['school.p07_unlisted']);
});

test('AC6: a new unnamed route is reported too', function () {
    Route::post('/p07-unnamed-hook', fn () => 'x');

    expect(matrixGaps())->toBe(['POST p07-unnamed-hook']);
});

test('AC6: every matrix cell resolves for every role (matrix size reported in the evidence)', function () {
    $matrix = require base_path('tests/Authorization/matrix.php');
    $cells = 0;

    foreach ($matrix as $expect) {
        foreach (array_keys(MatrixRunner::roles()) as $label) {
            expect(MatrixRunner::expected($expect, $label))->toBeInt();
            $cells++;
        }
    }

    expect($cells)->toBe(count($matrix) * count(MatrixRunner::roles()));
});
