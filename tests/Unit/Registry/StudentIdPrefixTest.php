<?php

declare(strict_types=1);

use App\Modules\Registry\Codes\StudentIdPrefix;

// §10.2.2 B, D-52, §33.6 "Student ID tests: correct CC/DD/SSSS derivation with leading zeros" (LID-03, prepared in
// Prompt 10 for the Student ID generator of Prompt 16).

test('§33.6: CC-DD-SSSS derivation with leading zeros', function (string $school, string $prefix) {
    expect(StudentIdPrefix::fromSchoolCode($school))->toBe($prefix);
})->with([
    ['06001001', '06-01-0001'],
    ['04002001', '04-02-0001'],
    ['01099999', '01-99-0999'],
    ['15010120', '15-10-0120'],
]);

test('D-52: a district sequence above 99 can never produce a Student ID prefix', function () {
    StudentIdPrefix::fromSchoolCode('06100001');
})->throws(InvalidArgumentException::class, 'D-52');

test('malformed school codes are refused', function (string $code) {
    expect(fn () => StudentIdPrefix::fromSchoolCode($code))->toThrow(InvalidArgumentException::class);
})->with(['6001001', '060010011', '0600100A', '06000001', '06001000', '']);
