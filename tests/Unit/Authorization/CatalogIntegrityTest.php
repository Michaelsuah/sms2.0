<?php

declare(strict_types=1);

use App\Modules\Authorization\Catalog\CatalogDocument;
use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Authorization\Catalog\RoleTemplates;
use App\Support\Audit\AuditDomain;

// Prompt 07 task 1–2 (AUZ-02, D-61, Q-073): the catalog data is consistent, and the generated document is current.

test('permission keys are unique per domain and well formed', function (AuditDomain $domain) {
    $keys = array_map(fn ($d) => $d->key, PermissionCatalog::forDomain($domain));

    expect($keys)->toBe(array_values(array_unique($keys)))->each->toMatch('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/');
})->with([AuditDomain::Platform, AuditDomain::Governance, AuditDomain::School]);

test('every template names only permissions of its own domain catalog', function (AuditDomain $domain) {
    $keys = array_map(fn ($d) => $d->key, PermissionCatalog::forDomain($domain));

    foreach (RoleTemplates::forDomain($domain) as $role => $template) {
        expect(array_values(array_diff($template['permissions'], $keys)))->toBe([], "{$role} names an unknown permission");
    }
})->with([AuditDomain::Platform, AuditDomain::Governance, AuditDomain::School]);

test('every central permission requires MFA (D-61 platform staff and governance officers)', function () {
    foreach ([...PermissionCatalog::forDomain(AuditDomain::Platform), ...PermissionCatalog::forDomain(AuditDomain::Governance)] as $d) {
        expect($d->requiresMfa)->toBeTrue($d->qualifiedKey());
    }
});

test('the D-61 baseline school roles all exist as templates', function () {
    $config = require dirname(__DIR__, 3).'/config/alt.php';

    expect(array_keys(RoleTemplates::forDomain(AuditDomain::School)))->toContain(...$config['auth']['mfa']['d61_school_role_keys']);
});

test('MFA stays optional for teachers, registrars, students and parents (no MFA-flagged permission, Q-073)', function (string $role) {
    $flagged = array_map(fn ($d) => $d->key, array_filter(PermissionCatalog::forDomain(AuditDomain::School), fn ($d) => $d->requiresMfa));

    expect(array_intersect(RoleTemplates::forDomain(AuditDomain::School)[$role]['permissions'], $flagged))->toBe([]);
})->with(['teacher', 'registrar', 'student', 'parent', 'librarian', 'driver', 'online_learning_student']);

test('the prompt\'s named school permissions are in the catalog', function () {
    $keys = array_map(fn ($d) => $d->key, PermissionCatalog::forDomain(AuditDomain::School));

    expect($keys)->toContain(
        'grades.authorized_correction', 'academic.manage_rules', 'grades.receive_change_alerts',
        'holds.enable_type', 'holds.place', 'holds.review', 'holds.release', 'holds.exception',
        'transfers.initiate', 'transfers.record_consent', 'transfers.approve_packet', 'transfers.manage_codes', 'transfers.verify_accept',
        'payroll.process', 'payroll.configure', 'documents.signature_images', 'sms.emergency', 'students.register_offline', 'export.data',
    );
});

test('docs/security/permission-catalog.md is generated from the current catalog', function () {
    expect((string) file_get_contents(dirname(__DIR__, 3).'/'.CatalogDocument::PATH))
        ->toBe(CatalogDocument::render(), 'Run: php artisan authorization:catalog-doc');
});
