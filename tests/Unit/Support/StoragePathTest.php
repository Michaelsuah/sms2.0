<?php

declare(strict_types=1);

use App\Support\Files\StoragePath;
use App\Support\Tenancy\TenantKey;
use Carbon\CarbonImmutable;

// Prompt 04 §11: storage paths carry the tenant identity (TEN-05). Cross-tenant URL tests follow in Prompt 05.

$ulid = '01JD8Z3Y4X5W6V7T8S9R0QPNMK';
$at = CarbonImmutable::parse('2026-03-09 12:00', 'UTC');

test('a school file path starts with the school key', function () use ($ulid, $at) {
    expect(StoragePath::for(new TenantKey('demo1'), 'students', 'jpg', $ulid, $at))->toBe("demo1/students/2026/03/{$ulid}.jpg");
});

test('a platform file path starts with "central"', function () use ($ulid, $at) {
    expect(StoragePath::for(null, 'reports', 'pdf', $ulid, $at))->toBe("central/reports/2026/03/{$ulid}.pdf");
});

test('two schools never share a path for the same file ID', function () use ($ulid, $at) {
    expect(StoragePath::for(new TenantKey('school-a'), 'students', 'jpg', $ulid, $at))
        ->not->toBe(StoragePath::for(new TenantKey('school-b'), 'students', 'jpg', $ulid, $at));
});

test('path segments cannot be used for traversal or personal data', function (string $module, string $ext, string $id) use ($at) {
    expect(fn () => StoragePath::for(null, $module, $ext, $id, $at))->toThrow(InvalidArgumentException::class);
})->with([
    ['../etc', 'pdf', '01JD8Z3Y4X5W6V7T8S9R0QPNMK'],
    ['reports', 'p/df', '01JD8Z3Y4X5W6V7T8S9R0QPNMK'],
    ['reports', 'pdf', 'John_Doe_birth_certificate'],
    ['Reports', 'pdf', '01JD8Z3Y4X5W6V7T8S9R0QPNMK'],
]);

test('tenant keys are path-safe and "central" is reserved', function (string $key) {
    expect(TenantKey::tryFrom($key))->toBeNull();
})->with(['central', '../x', 'Demo1', '', '-a', 'a b']);
