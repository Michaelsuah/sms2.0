<?php

declare(strict_types=1);

// TEN-01 (§9.2, §9.2.1, D-11): the central database holds only registry/metadata and the §9.2.1 central records.
// Every table created by a central migration must be on this list, with the section that justifies it. Adding a
// central table means adding it here with its justification, which a reviewer checks against §9.2/§9.2.1
// (docs/database/data-ownership.md). School operational tables belong in database/migrations/tenant.

const CENTRAL_TABLES = [
    // Laravel infrastructure (Prompt 00/04). `users` and `password_reset_tokens` were removed in Prompt 06 (P04-F5).
    'sessions' => 'Laravel default (SESSION_DRIVER=database only)',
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
    // Prompt 06 identities (ADR 0009): platform staff and governance officers are central identities (§16.3
    // domains 1-2; §9.2 "other AfroLandTech platform-level records"); school identities stay in each school's database.
    'central_users' => '§9.2 other AfroLandTech platform-level records; §16.3 domains 1-2 (data-ownership A4)',
    'central_roles' => '§16.1.1 platform/governance roles (minimal; Prompt 07 extends)',
    'central_user_roles' => '§16.1.1 role assignments of central users',
    'central_mfa_factors' => '§18.5 MFA of central users (D-61)',
    'central_recovery_codes' => '§18.5 recovery codes of central users',
    'central_login_events' => '§18.3 login history of central users',
    'central_user_sessions' => '§18.3 session list of central users',
    'central_password_resets' => '§18.3 password reset of central users',
    'devices' => '§9.2 "device registry (Section 14.6)", §14.6.1 (opaque user reference)',
    'device_status_history' => '§14.6.1 device status history, §14.6.3',
    'governance_identity_links' => '§16.3 Principal dual role link',
    // Prompt 07 authorization (ADR 0010): the permission catalog is platform-level (§16); platform and governance
    // grants are central records; maker-checker for central operations (D-60). School copies live in each school DB.
    'central_permissions' => '§16 platform-level permission catalog (platform + governance domains, §16.3)',
    'central_role_permissions' => '§16.1.1 grants of platform/governance roles',
    'central_approval_requests' => '§18.5 D-60 maker-checker for central operations',
    'central_approval_decisions' => '§18.5 D-60 approver decisions for central operations',
    // Prompt 08 feature management (ADR 0011): the catalog and per-school activation states are platform registry
    // records (§9.2 tenant registry, §21.1 "Central feature activation: feature catalog and tenant registry", §8.7).
    'features' => '§8.7.1 feature catalog (FEA-01)',
    'feature_dependencies' => '§8.7.1/§8.7.2 catalog dependencies',
    'plans' => '§8.7.2 plan entitlements (prices: Prompt 26)',
    'plan_features' => '§8.7.2 features included in each plan',
    'tenant_feature_overrides' => '§8.7.2 school-level grant/withhold overrides',
    'tenant_feature_states' => '§8.7.4 D-66 per-school activation states',
    'tenant_feature_state_history' => '§8.7.2 activation history (append-only)',
    'feature_change_requests' => '§8.4.1 school requests for feature changes (no personal data; requester ID only)',
    // Prompt 10 registries (ADR 0013): §8.5 "lives in the central platform database"; §8.6.4 assignment records.
    'countries' => '§8.8.5 country reference of the geographic registry (GEO-06)',
    'counties' => '§8.5 education county registry (GEO-01)',
    'districts' => '§8.5 education district registry (GEO-01)',
    'schools' => '§8.5 school registry and permanent school codes (GEO-01)',
    'code_counters' => '§8.5 per-parent code sequences in locked transactions',
    'school_district_assignments' => 'D-39 dated current administrative district (GEO-03)',
    'governance_assignments' => '§8.6.4 governance assignment records (GOV-01)',
    'governance_assignment_history' => '§8.6.4 assignment history (append-only)',
    // Prompt 11 backup and recovery (ADR 0014): platform responsibility (§19, §8.2); §19.1 "export history ... kept in
    // the central platform database (Section 9.2)"; §19.3 "results recorded". No school data, no credential.
    'backup_runs' => '§19, §19.3 platform backup runs (BAK-01)',
    'export_jobs' => '§19.1 tenant export history (EXP-01)',
    'restore_drills' => '§19.3 restore test results (BAK-02)',
    'issuance_holds' => 'Q-023 safe default: identifier issuance paused after a restore (§8.5, §19.3)',
    // Prompt 12 onboarding (ADR 0017): §8.5 "AfroLandTech Platform Administration owns this profile; it lives in the
    // central platform database"; §8.2 provisioning and platform-level audit; §8.4 audited support access.
    'school_categories' => '§8.5 platform-managed school categories (GEO-04)',
    'school_levels' => '§8.5 platform-managed school levels (GEO-04)',
    'onboarding_records' => '§8.5 Figure 6, §15.7 onboarding records and approval (PLT-02)',
    'school_profiles' => '§8.5 central onboarding profile, source of truth (GEO-04, PLT-03)',
    'school_profile_levels' => '§8.5 levels a school offers',
    'school_profile_history' => '§8.5 audited profile corrections (append-only)',
    'principal_contacts' => '§8.5 Principal contact, dated history, restricted (encrypted)',
    'provisioning_runs' => '§8.2, §9.3, §9.9 provisioning workflow runs (TEN-09)',
    'provisioning_steps' => '§9.9 provisioning step log (no school data)',
    'profile_change_requests' => '§8.5 school change requests applied by AfroLandTech (PLT-03)',
    'support_sessions' => '§8.4, AUZ-05 time-limited audited support access sessions',
    'central_account_activations' => '§18.3/§18.5 single-use activation links of central users (D6-5)',
    // Prompt 13 lifecycle and tenant export (ADR 0018): §9.10.7 "the central platform database's tenant registry must
    // be able to hold" these records; §19.1 export history and downloads in the central platform database.
    'retention_agreements' => '§9.10.7, D-25 per-tenant timings by approved written agreement (OFF-08)',
    'tenant_lifecycle_notices' => '§9.10.7 deletion warning log; D-24 stage notices; D-46 export notices',
    'reactivation_requests' => '§9.10.3, D-23 reactivation after the final warning with platform approval (OFF-03)',
    'data_classifications' => '§9.10.4 data classification for deletion (OFF-04)',
    'deletion_requests' => '§9.10.7/§9.10.8 authorized deletion approval requests (OFF-06)',
    'deletion_approvals' => '§9.10.8 two-person deletion approvals (D-21, append-only)',
    'deletion_audit' => '§9.10.7 deletion audit log and data-deletion verification (append-only)',
    'deletion_evidence_packages' => 'EV-01 / Q-134 permanent deletion evidence package, survives the school database (append-only)',
    'school_reactivation_requests' => '§9.10.3 reactivation requested by the school (Q-131, OFF-03)',
    // Prompt 14 School Network Map (ADR 0019): §8.5 "coordinates are centrally owned onboarding data" and §8.8.2 the
    // single school-location registry with verification and history; D-62 base-map releases.
    'school_locations' => '§8.5, §8.8.2 location captures and corrections awaiting or after verification (MAP-01, MAP-02)',
    'school_location_history' => '§8.8.2 location history: previous coordinates, reviewer, time and reason (append-only)',
    'location_correction_requests' => '§8.8.2 a school\'s own location correction proposal (MAP-02)',
    'map_releases' => 'D-62, §8.8.3 versioned and checksummed base-map releases (MAP-05)',
    'tenant_export_downloads' => '§19.1 single-use download links and every download (EXP-01)',
    'structured_exports' => '§9.10.7 data export records of the school\'s structured export (OFF-05)',
    // Prompt 16 (ADR 0021): the AfroLandTech Learner Identity Registry (§9.2.1 row "AfroLandTech Learner Identity Registry",
    // §10.2.2 A). Identity data only: never grades, attendance, finance, health, welfare, discipline or guardians.
    'learners' => '§9.2.1 Learner Identity Registry, §10.2.2 A (D-08, D-52)',
    'learner_name_variations' => '§10.2.2 A known name variations',
    'learner_registrations' => '§10.2.2 A registration history (tenant reference, Student ID, dates)',
    'learner_external_ids' => '§10.2.2 A, E external identifiers with issuing authority',
    'identity_match_requests' => '§10.2.2 C match calls (hash of the fields only), rate limit and audit trail',
    'identity_review_queue' => '§10.2.2 C possible duplicates for the identity reviewer (§16.1.1)',
    'identity_corrections' => '§10.2.2 G corrections and merges requested by schools (D-60 row 3)',
    // Prompt 18 (ADR 0023): §9.2 "central SMS credit records"; §9.2.1 "SMS credit balances and consumption records
    // without message content". Quantities only; school message content stays in the school's database.
    'sms_credit_accounts' => '§9.2.1, §12.5 one SMS credit account per school, plus the platform account (D18-2)',
    'sms_credit_ledger' => '§12.5, D-29–D-32 append-only, non-expiring credit ledger (SMS-01)',
    'sms_reservations' => '§12.5 atomic send-time reservations (SMS-02), D-31 emergency part, D18-5 scheduled',
    'sms_platform_terms' => 'D18-1 platform term table when a school has no dated term (D-31)',
    'sms_emergency_allowances' => 'D-31 per-term emergency allowance use, recovery and carry-forward (SMS-03)',
    'sms_capacity_purchases' => '§12.5 AfroLandTech capacity purchases from the provider for reconciliation (append-only)',
    'sms_provider_messages' => '§12.3 provider message id → school and delivery for delivery reports; no content, no number',
    'sms_alerts' => '§12.5 low-balance and unusual-consumption alerts; D-31 emergency use; D18-2 platform account below zero',
    'sms_settings' => 'D18-6 editable SMS defaults (emergency allowance, unusual-consumption thresholds)',
    'fake_sms_outbox' => 'Development/test only: what the Fake SMS provider "sent" (encrypted); never used in production',
    // §12.6 platform-originated notices (onboarding applicants, AfroLandTech staff alerts): the engine's platform store.
    'platform_notification_requests' => '§12.2, §12.6 platform notification requests',
    'platform_notification_deliveries' => '§12.3 delivery tracking of platform notices',
    'platform_notification_attempts' => '§12.3 delivery attempts of platform notices',
    'platform_notifications' => '§12.1 in-app notices for central users',
    'platform_sms_messages' => '§12.3 SMS history of platform messages (D18-2 platform account)',
    'platform_sms_recipients' => '§12.3 per-recipient SMS status of platform messages',
    'identity_merge_events' => '§10.2.2 G append-only merge history for unmerge',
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
    expect($created)->toContain('central_users', 'tenants', 'tenant_databases', 'publications')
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
