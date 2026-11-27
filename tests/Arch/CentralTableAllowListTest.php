<?php

declare(strict_types=1);

// TEN-01 (§9.2, §9.2.1, D-11): the central database holds only registry/metadata and the §9.2.1 central records.
// Every table created by a central migration must be on this list, with the section that justifies it. Adding a
// central table means adding it here with its justification, which a reviewer checks against §9.2/§9.2.1
// (docs/database/data-ownership.md). School operational tables belong in database/migrations/tenant.

const CENTRAL_TABLES = [
    // Laravel infrastructure (Prompt 00/04); `users` is redesigned in Prompt 06 (P04-F5).
    'users' => 'Laravel default, identities (Prompt 06)',
    'password_reset_tokens' => 'Laravel default (Prompt 06)',
    'sessions' => 'Laravel default',
    'cache' => 'Laravel default',
    'cache_locks' => 'Laravel default',
    'jobs' => 'Laravel default (queue)',
    'job_batches' => 'Laravel default (queue)',
    'failed_jobs' => 'Laravel default (queue); payloads carry IDs only (P04-F6)',
    // Prompt 04 foundations.
    'audit_events' => '§18.1 platform audit (AUD-01)',
    'idempotency_keys' => 'IR-03, platform requests',
    'file_objects' => '§9.2.1 platform files metadata (FS-01)',
    'publications' => '§9.2.1 public publication store (PUB-05)',
    // Prompt 05 tenant registry.
    'tenants' => '§9.2 schools/tenant registry, §9.3 Table 17',
    'tenant_databases' => '§9.2 database connection/assignment information per school',
    'tenant_status_history' => '§9.10.1, §9.10.7 tenant status (OFF-01)',
];

test('every table created by a central migration is on the central allow-list', function () {
    $created = [];
    foreach (glob(dirname(__DIR__, 2).'/database/migrations/central/*.php') as $file) {
        preg_match_all("/Schema::(?:connection\\([^)]*\\)->)?create\\(\\s*'([a-z0-9_]+)'/", (string) file_get_contents($file), $m);
        $created = [...$created, ...$m[1]];
    }

    // Prompt 04 table helpers create their table by constant (AuditEventsTable, IdempotencyTable, FileObjectsTable).
    $created = [...$created, 'audit_events', 'idempotency_keys', 'file_objects'];

    // Positive control: the scan really finds the tables (an empty scan would pass vacuously).
    expect($created)->toContain('users', 'tenants', 'tenant_databases', 'publications')
        ->and(array_values(array_diff(array_unique($created), array_keys(CENTRAL_TABLES))))->toBe([]);
});

test('no tenant migration table is also created centrally, except the shared Prompt 04 foundation tables', function () {
    $tenant = [];
    foreach (glob(dirname(__DIR__, 2).'/database/migrations/tenant/*.php') as $file) {
        preg_match_all("/Schema::(?:connection\\([^)]*\\)->)?create\\(\\s*'([a-z0-9_]+)'/", (string) file_get_contents($file), $m);
        $tenant = [...$tenant, ...$m[1]];
    }

    expect(array_values(array_intersect($tenant, array_diff(array_keys(CENTRAL_TABLES), ['audit_events', 'idempotency_keys', 'file_objects']))))->toBe([]);
});
