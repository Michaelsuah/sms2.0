<?php

declare(strict_types=1);
use App\Modules\AcademicCalendar\AcademicCalendarServiceProvider;
use App\Modules\AcademicCalendar\Provisioning\AcademicStructureHook;
use App\Modules\Authorization\AuthorizationServiceProvider;
use App\Modules\Authorization\Catalog\CatalogSync;
use App\Modules\Backup\BackupServiceProvider;
use App\Modules\Classes\ClassesServiceProvider;
use App\Modules\ClassSponsors\ClassSponsorsServiceProvider;
use App\Modules\Dashboard\DashboardServiceProvider;
use App\Modules\Dashboard\Setup\SetupChecklistSeeder;
use App\Modules\Enrollment\EnrollmentServiceProvider;
use App\Modules\FeatureManagement\FeatureManagementServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\LearnerIdentity\LearnerIdentityServiceProvider;
use App\Modules\Mapping\MappingServiceProvider;
use App\Modules\Monitoring\MonitoringServiceProvider;
use App\Modules\Notifications\NotificationsServiceProvider;
use App\Modules\Onboarding\OnboardingServiceProvider;
use App\Modules\PlatformAdmin\PlatformAdminServiceProvider;
use App\Modules\Registry\RegistryServiceProvider;
use App\Modules\SchoolConfig\SchoolConfigServiceProvider;
use App\Modules\SmsCredits\SmsCreditsServiceProvider;
use App\Modules\Staff\StaffServiceProvider;
use App\Modules\Students\StudentsServiceProvider;
use App\Modules\Subjects\SubjectsServiceProvider;
use App\Modules\Tenancy\TenancyServiceProvider;
use App\Modules\TenantExport\TenantExportServiceProvider;
use App\Modules\TenantLifecycle\TenantLifecycleServiceProvider;
use App\Modules\Timetable\TimetableServiceProvider;

/*
| AfroLandTech platform-standard values (Prompt 04 task 11, ADRs 0004–0007).
|
| This file holds values that the architecture fixes for the whole platform, and technical defaults recorded as
| implementation recommendations in the ADRs. It NEVER holds prices, fees, exchange rates, provider terms or other
| commercial values. Those are database configuration entered by AfroLandTech (Prompts 18 and 26, D-32, D-34, EV-11).
*/

return [

    // Reported by browsers and the PWA with device registration (§14.6.1 "app version").
    'app_version' => env('ALT_APP_VERSION', '2.0.0-dev'),

    // Module service providers (ADR 0004). Each module under app/Modules/<Module>/ registers its provider here.
    'modules' => [
        TenancyServiceProvider::class,
        IdentityServiceProvider::class,
        AuthorizationServiceProvider::class,
        RegistryServiceProvider::class,
        FeatureManagementServiceProvider::class,
        DashboardServiceProvider::class,
        BackupServiceProvider::class,
        MonitoringServiceProvider::class,
        OnboardingServiceProvider::class,
        PlatformAdminServiceProvider::class,
        TenantLifecycleServiceProvider::class,
        TenantExportServiceProvider::class,
        MappingServiceProvider::class,
        AcademicCalendarServiceProvider::class,
        SchoolConfigServiceProvider::class,
        LearnerIdentityServiceProvider::class,
        StudentsServiceProvider::class,
        // Prompt 17: the rest of the base school record set (ADR 0022).
        StaffServiceProvider::class,
        ClassesServiceProvider::class,
        SubjectsServiceProvider::class,
        ClassSponsorsServiceProvider::class,
        EnrollmentServiceProvider::class,
        TimetableServiceProvider::class,
        // Prompt 18: the central SMS credit ledger and the Notification Engine (ADR 0023).
        SmsCreditsServiceProvider::class,
        NotificationsServiceProvider::class,
    ],

    // Prompt 12 (ADR 0017): provisioning hooks filled by later prompts. Null = the step is recorded as "pending_hook"
    // with its instruction; nothing is invented. academic_structure_hook: a class with run(), executed inside the new
    // school. Prompt 15 (P12-F4, ADR 0020 §8): set; the default configuration stays empty (Q-027).
    'onboarding' => [
        'academic_structure_hook' => AcademicStructureHook::class,
        // N12-7 [REC]: tenant key = prefix + school code (s06001001). Tests use a random prefix per run so parallel
        // test processes never share a school database name.
        'tenant_key_prefix' => 's',
    ],

    // Prompt 11 (ADR 0014; BAK-01, BAK-02, EXP-01; §19, §19.3, D-36). The backup schedule, retention and destination are
    // the backup agent's operational configuration (ALT_BACKUP_* in its environment, infra/backup). The application
    // only keeps the confirmed targets used to judge restore drills, and the restore verifier's settings.
    'backup' => [
        // D-36 confirmed targets (targets, not guarantees): database RPO 1 hour; single school RTO 4 hours; whole
        // platform RTO 8 hours. File storage RPO 24 hours (§19.3, retained from v1.3).
        'targets' => [
            'rpo_database_seconds' => 3600,
            'rto_school_seconds' => 4 * 3600,
            'rto_platform_seconds' => 8 * 3600,
            'rpo_files_seconds' => 24 * 3600,
        ],
        // How long backup:restore-tenant waits for the agent, and how often it looks (operational).
        'restore_wait_seconds' => (int) env('ALT_BACKUP_RESTORE_WAIT_SECONDS', 4 * 3600),
        'restore_poll_seconds' => (int) env('ALT_BACKUP_RESTORE_POLL_SECONDS', 2),
        // Every restore target is a new alt_restore_<drill id> database; the restore account has rights on nothing else.
        'restore_prefix' => 'alt_restore_',
        // A scheduled backup older than this is reported as missing by backup:status and the metrics (26 h covers a
        // nightly run plus its duration).
        'stale_after_seconds' => (int) env('ALT_BACKUP_STALE_AFTER_SECONDS', 26 * 3600),
    ],

    // Prompt 13 (ADR 0018; OFF-01–OFF-08, §9.10, D-20–D-27). The timings are AfroLandTech platform policy (D-20):
    // configuration, never code. A school gets other values only through an approved written retention agreement
    // (D-25, retention_agreements). The warning sits INSIDE the retention period and never moves the date; the
    // additive 30 + 90 + 14 = 134-day reading is superseded and must not be implemented.
    'lifecycle' => [
        'grace_days' => 30,
        'retention_days' => 90,
        'final_warning_days' => 14,
        // Business days for "notify within one business day" (D-46): Monday to Friday, less the public holidays that
        // AfroLandTech enters here (Q-128). None are invented: the list starts empty.
        'public_holidays' => [],
        // The ready-made parent notice (D-24). The school decides whether and how to use it.
        'parent_notice_template' => 'resources/templates/lifecycle/parent-notice.md',
        // EV-01 / EV-24: while open, Category 2 is never deleted and academic records are never deleted in production.
        'deletion_gates' => ['EV-01', 'EV-24'],
        // §9.10.5 "immediately before Permanent Deletion executes" [IMPL-REC, code review C13-6]: a pre-deletion backup
        // older than this when the deletion is about to run is taken again, and the deletion waits for the new one.
        'pre_deletion_backup_max_age_hours' => 24,
    ],

    // Prompt 13 (ADR 0018; EXP-01, §19.1, D-45–D-47).
    'tenant_export' => [
        // §19.1 "Manual export files follow the backup retention policy unless a shorter expiry is set". The policy
        // for manual exports is ADR 0014 B11 (never pruned automatically; removed by an operator). [IMPL-REC] A shorter
        // expiry, when set, is 1 to 14 days (the daily backup retention window of ADR 0014 B11).
        'manual_max_expiry_days' => 14,
        // D13-1 [IMPL-REC]: the agent stages a copy encrypted to AfroLandTech's export public key; the single-use link
        // is valid for this long once the copy is ready, and the staged copy is deleted after the download or expiry.
        'download_link_minutes' => 15,
        'staging_dir' => 'platform-exports',
        // D-47 / EV-16: a raw database export to a school stays disabled until the contract terms are recorded.
        'raw_to_school_gate' => 'EV-16',
        // §19.1 / D-46 reason categories. Legal hold and security investigation suppress the school notice.
        'reason_categories' => [
            'backup_verification' => 'Backup or restore verification',
            'infrastructure_move' => 'Infrastructure move (§9.7)',
            'offboarding' => 'Offboarding safety copy',
            'support' => 'Support requested by the school',
            'legal_hold' => 'Legal hold',
            'security_investigation' => 'Security investigation',
        ],
        'notice_suppressed_for' => ['legal_hold', 'security_investigation'],
        // Structured self-service export (§9.10.5): how long the school's download stays available.
        'structured_expiry_days' => 7,
    ],

    // Prompt 11 (ADR 0015; INF-02, §19.2.4): application metrics written as a Prometheus textfile for node-exporter.
    // There is no HTTP metrics endpoint ("no public monitoring endpoints").
    'monitoring' => [
        // Null = storage/app/monitoring (resolved at run time: config files are also read without a booted app).
        'textfile_dir' => env('ALT_METRICS_TEXTFILE_DIR'),
        // The Supervisor/compose queue names (§19.2.2).
        'queues' => ['notifications', 'sync', 'billing', 'aggregation', 'reports', 'default'],
        // Request duration histogram buckets in seconds (§24.1: typical server response under 1 second).
        'http_buckets' => [0.1, 0.25, 0.5, 1, 2, 3, 5, 10],
        'record_requests' => (bool) env('ALT_METRICS_RECORD_REQUESTS', true),
    ],

    // Prompt 10 (§8.5, D-52, Q-022 safe default): near-limit warning thresholds of the code sequences. The limits
    // themselves (99 counties, 99 districts per county, 999 schools per district) are fixed in CodeLimits.
    'registry' => [
        'warn_at' => [
            'platform' => (int) env('ALT_REGISTRY_WARN_COUNTIES', 90),
            'county' => (int) env('ALT_REGISTRY_WARN_DISTRICTS', 90),
            'district' => (int) env('ALT_REGISTRY_WARN_SCHOOLS', 900),
        ],
    ],

    // Prompt 14 (§8.8, MAP-01–MAP-05, ADR 0019). Every number here is an implementation recommendation (IMPL-REC),
    // to be measured or confirmed; none is a product decision.
    // Prompt 16 (ADR 0021 §5): the Learner Identity Service match call is rate-limited per user and per school
    // (§10.2.2 C, Prompt 16 §10 "every service call is audited and rate-limited"). IMPL-REC values, not product rules.
    'learner_identity' => [
        'match_per_user_per_minute' => (int) env('ALT_LID_MATCH_PER_USER_PER_MINUTE', 20),
        'match_per_school_per_hour' => (int) env('ALT_LID_MATCH_PER_SCHOOL_PER_HOUR', 600),
        // IMPL-REC (review S16-1): identifiers that matched a learner whose details did not agree, per user per day,
        // before a security alert. Not a product rule.
        'uncorroborated_identifiers_per_user_per_day' => (int) env('ALT_LID_UNCORROBORATED_PER_USER_PER_DAY', 10),
        // IMPL-REC (review S16-4): requests to AfroLandTech and external identifiers recorded, per user per hour.
        'school_requests_per_user_per_hour' => (int) env('ALT_LID_SCHOOL_REQUESTS_PER_USER_PER_HOUR', 30),
    ],

    // Prompt 17 (P15-F11, Prompt 15 security review S15-6): staff invitations one administrator may send per hour.
    // IMPL-REC, not a product rule.
    'staff_invitations' => [
        'per_administrator_per_hour' => (int) env('ALT_STAFF_INVITATIONS_PER_ADMIN_PER_HOUR', 20),
    ],

    'mapping' => [
        // How long a capture waits for verification before its D-60 request expires (then it must be captured again).
        'verification_ttl_days' => (int) env('ALT_MAP_VERIFICATION_TTL_DAYS', 90),
        // Reported device accuracy above this many metres is shown as a warning (never a refusal: §8.8.2 "manual
        // correction is always possible").
        'accuracy_warning_m' => 100,
        // PLAUSIBILITY HINT ONLY, per country code of the county (GEO-06). A generous box around the country: a point
        // outside it is shown as a warning the maker must confirm. It is never treated as proof of location and never
        // as a boundary check (§8.8.2 "A rough bounding box is never treated as proof of location").
        'plausibility' => [
            'LR' => ['min_lat' => 4.0, 'max_lat' => 9.0, 'min_lon' => -12.0, 'max_lon' => -7.0],
        ],
        // Point-in-country check (§8.8.2): only with AUTHORITATIVE boundary data held locally (EV-13). Until EV-13 is
        // closed, no boundary check runs and no boundary claim is made. path: a GeoJSON Polygon/MultiPolygon file.
        // 'authoritative' is a LITERAL false, like public.ev12_closed: no environment variable can turn boundary claims
        // on. It changes only by a reviewed code change after AfroLandTech records EV-13 as closed in docs/decisions/.
        'boundary' => [
            'authoritative' => false,
            'path' => env('ALT_MAP_BOUNDARY_PATH'),
        ],
        // GeoJSON endpoints (§8.8.4): at most this many points per response (the client narrows the view or filters for
        // more), and a short server-side cache per scope, bounding box and filter.
        'geo' => [
            'max_features' => 500,
            'cache_seconds' => 60,
            'list_page_size' => 25,
        ],
        // Tile service behind Nginx (§8.8.3). The browser loads the style from here; tiles, fonts and the style are
        // self-hosted. Production hostname (maps.<domain>) is decided in Prompt 43.
        'tiles' => [
            'url' => env('ALT_MAP_TILES_URL', '/tiles'),
            'style' => env('ALT_MAP_STYLE', 'alt-base'),
            // Null means storage/maps (resolved in MapReleases::root(); config files load without the app in unit tests).
            'releases_path' => env('ALT_MAP_RELEASES_PATH'),
        ],
        // EV-12 (§26.2 row 12): the public map stays disabled until the map dataset and asset licences are verified and
        // AfroLandTech records EV-12 as closed. Turning the public map on also needs the public directory (Prompt 33).
        'public' => [
            'ev12_closed' => false,
        ],
    ],

    'tenancy' => [
        // ADR 0008 [REC] (Prompt 05, §9.3, IR-01). Naming of each school's database and its own MySQL user.
        'database_prefix' => 'alt_tenant_',
        'user_prefix' => 'alt_t_',
        // Host for NEW school databases. An existing school's host lives in tenant_databases (TEN-10, §9.7).
        'default_host' => env('TENANT_DB_HOST', env('DB_HOST', '127.0.0.1')),
        'default_port' => (int) env('TENANT_DB_PORT', env('DB_PORT', 3306)),
        // MySQL host part of each school user. Production narrows it to the application server (Prompt 43 runbook).
        'user_host' => env('TENANT_DB_USER_HOST', '%'),
        'migrations_path' => 'database/migrations/tenant',
        // Default seeders run on every new school database: the school permission catalog and role templates (Prompt 07,
        // CatalogSync), the guided-setup checklist (Prompt 09, SetupChecklistSeeder), academic defaults
        // (Prompt 15). Each class has a run() method and runs inside the school's resolved context.
        'seeders' => [CatalogSync::class, SetupChecklistSeeder::class],
        // ADR 0008 [REC]: AUZ-05 support access is time-limited. Technical defaults, not product decisions.
        'support_access_default_minutes' => 30,
        'support_access_max_minutes' => 120,
        // Production guard for tenants:migrate (rule 8). Prompt 43 fixes the record format.
        'deployment_authorizations_path' => 'docs/decisions/deployments',
    ],

    'auth' => [
        // Prompt 06, ADR 0009. Every number below is a platform-standard default labelled IMPL-REC (Q-072, accepted
        // by AfroLandTech on 27 Nov 2026 as configuration it may change). Schools may only tighten them (§22.1).
        'password' => [
            'min_length' => 10,
            // Laravel Password::uncompromised() (k-anonymity range query). When the service cannot be reached the
            // check passes and the local list below still applies (offline-safe fallback).
            'breach_check_remote' => (bool) env('ALT_PASSWORD_BREACH_REMOTE', true),
            'local_denylist' => 'resources/security/common-passwords.txt',
        ],
        'reset' => [
            'expire_minutes' => 30,
        ],
        // Prompt 12 (D6-5, ADR 0017 §5) IMPL-REC: invitation and factor-reset activation links. Long enough for a
        // school administrator who reads email once a day; single use; a new link replaces older ones.
        'activation' => [
            'expire_hours' => 72,
        ],
        'mfa' => [
            'issuer' => 'AfroLandTech SMS',
            'recovery_codes' => 10,
            // RFC 6238: 30-second steps; one step either side is accepted for clock drift.
            'totp_window' => 1,
            'sms_code_ttl_minutes' => 10,
            // Wrong codes allowed before the sign-in is ended and must start again.
            'max_attempts' => 5,
            // D-61 (§18.5, Q-073): school roles that always require MFA, whatever a school configures. Every central
            // identity (platform staff, governance officers) always requires MFA. Prompt 07 also flags any role that
            // holds a privileged permission. Keys are the baseline role keys seeded in Prompt 07.
            'd61_school_role_keys' => [
                'school_administrator', 'principal', 'vice_principal_academics', 'bursar', 'finance_staff',
                'payroll_officer', 'hr_officer',
            ],
        ],
        'session' => [
            'idle_minutes' => 30,
            'absolute_minutes' => 720,
            'privileged_idle_minutes' => 15,
            'privileged_absolute_minutes' => 480,
            // RequiresRecentAuth: password (and second factor) within this window for sensitive actions (Q-078).
            'recent_auth_minutes' => 10,
            // Last-activity writes to the session list are batched to at most one per this many seconds.
            'touch_interval_seconds' => 60,
        ],
        'lockout' => [
            // Failures inside the window before each attempt must wait (progressive delay, doubled each time).
            'delay_after' => 3,
            'delay_base_seconds' => 2,
            'delay_max_seconds' => 60,
            'account_threshold' => 5,
            'ip_threshold' => 20,
            'window_minutes' => 15,
            'lock_minutes' => 15,
        ],
        'school' => [
            // Q-074: parents may sign in with their phone number when enabled. Platform default; per-school
            // configuration arrives with school settings.
            'parent_phone_login' => (bool) env('ALT_PARENT_PHONE_LOGIN', false),
        ],
        'devices' => [
            // Active-day and session counters are updated at most once per this many seconds per device.
            'touch_interval_seconds' => 300,
        ],
    ],

    'authorization' => [
        // ADR 0010 [IMPL-REC]: a D-60 approval request expires after this many hours unless decided (security plan §5.1).
        'approval_ttl_hours' => 72,
        // ADR 0010 [IMPL-REC]: an approved request must be executed within this many hours of its approval.
        'approval_execute_within_hours' => 72,
    ],

    // Prompt 08 (FEA-01–FEA-06, ADR 0011): central feature activation.
    'features' => [
        // External validations (EV IDs, planning/risk-register) that AfroLandTech has closed. A catalog entry with a
        // production gate (financial holds EV-02, recordings EV-03, automated mobile money EV-09, live classes EV-14)
        // is refused in production until its EV ID is listed here. Listing one needs the AfroLandTech record that
        // closes it. Empty: every gate is open.
        'closed_external_gates' => [],
        // How long a computed impact preview is kept for the administrator to confirm (minutes).
        'preview_ttl_minutes' => 30,
    ],

    'money' => [
        // §10.6.2: AfroLandTech defines the supported currencies, LRD and USD at launch. A school picks its
        // operating currency, accepted currencies and per-currency precision from this list (Prompt 23).
        // "scale" is the platform default number of decimal places; a school may configure its own (FIN-03).
        'currencies' => [
            'LRD' => ['name' => 'Liberian Dollar', 'scale' => 2],
            'USD' => ['name' => 'United States Dollar', 'scale' => 2],
        ],
        // ADR 0005 [REC]: rounding applied when a result has more decimals than the currency scale.
        // One of: half_up (away from zero), half_even, half_down, up, down, ceiling, floor.
        'rounding' => 'half_up',
        // ADR 0005 [REC]: exchange rates are stored as DECIMAL(18,8) (docs/database/data-ownership.md §6.1).
        'rate_scale' => 8,
        // ADR 0005 [REC]: stored amounts are DECIMAL(19,4). A currency scale above this cannot be stored.
        'storage_scale' => 4,
    ],

    'files' => [
        // ADR 0006: private files live on a non-public disk. Signed links only; no public disk for private files.
        'disk' => env('ALT_FILES_DISK', 'local'),
        // Prompt 04 §10: signed URLs expire within 5 minutes by default and can never be issued for longer.
        'signed_url_ttl_seconds' => 300,
        'signed_url_max_ttl_seconds' => 300,
    ],

    'idempotency' => [
        // ADR 0005 [REC]: how long a key is remembered (IR-03). Replays after this are treated as new requests.
        'ttl_hours' => 24,
        // A request still "processing" after this many seconds is treated as abandoned and may be retried.
        'processing_timeout_seconds' => 300,
    ],

    'audit' => [
        // §9.10.4 Category 2 (legally retained). Until the legal retention period is verified (EV-01, EV-24),
        // audit events are never deleted. The retention job is built in Prompt 13 / Prompt 38.
        'retention' => [
            'category' => 2,
            'delete_after_days' => null,
            'gate' => 'EV-01',
        ],
        // ADR 0005 A7 [REC], Q-096: audit before/after snapshots keep personal values (names, dates of birth,
        // phone numbers), because §18.5 requires "full correction history with previous and new values". Only
        // secrets and the encrypted §18.5 fields are masked. Audit tables are read only by audit permissions.
        'redact_keys' => ['pin', 'otp', 'authorization', 'cookie', 'api_key', 'access_id', 'verification_code'],
        'redact_stems' => [
            'password', 'secret', 'token', 'recovery_code', 'mfa', 'totp', 'two_factor', 'card_number',
            'account_number', 'identity_document', 'payment_detail', 'passport', 'national_id',
        ],
    ],

    'logging' => [
        // ADR 0006: values of these keys become "[REDACTED]" in every log channel (SEC-10, §24). A key matches when
        // its snake_case name is listed, contains a stem, or ends with a suffix. Prompt 38 reviews the lists.
        'redact_keys' => [
            'name', 'surname', 'dob', 'pin', 'otp', 'authorization', 'cookie', 'api_key', 'access_id',
            'verification_code', 'recovery_codes', 'identity_document', 'identity_number', 'national_id',
            'payment_details', 'ip', 'user_agent', 'location', 'coordinates', 'latitude', 'longitude',
        ],
        'redact_stems' => [
            'password', 'secret', 'token', 'phone', 'email', 'mobile', 'msisdn', 'birth', 'address',
            'passport', 'card_number', 'account_number', 'identity_document', 'national_id', 'payment_detail',
            'recovery_code', 'mfa', 'totp', 'two_factor',
        ],
        'redact_suffixes' => ['_name', '_names'],
    ],

    'encryption' => [
        // §18.5 SEC-01, ADR 0006: key for sensitive fields (MFA secrets, identity documents, payment details).
        // Separate from APP_KEY. Held outside the repository and outside backups; never committed.
        'field_key' => env('ALT_FIELD_ENCRYPTION_KEY'),
        'previous_field_keys' => array_values(array_filter(explode(',', (string) env('ALT_FIELD_ENCRYPTION_PREVIOUS_KEYS', '')))),
        'cipher' => 'AES-256-GCM',
        // Column names that must use the SensitiveEncrypted cast (enforced by tests/Arch/SensitiveFieldsTest.php).
        'sensitive_column_patterns' => [
            '/(^|_)mfa_secret$/', '/(^|_)totp_secret$/', '/^two_factor_secret$/', '/recovery_codes$/',
            '/^identity_document/', '/^id_document/', '/^national_id_number$/', '/^passport_number$/',
            '/^payment_details/', '/^card_number$/', '/^bank_account_number$/', '/^mobile_money_account$/',
        ],
    ],

    'reporting' => [
        // ADR 0007: output filters every export passes through, in order. The D-59 small-count suppression
        // filter is added here in Prompt 34. Until then any export above school level is refused.
        'filters' => [],
    ],

    'suppression' => [
        // D-59 placeholder for Prompt 34: counts from 1 to threshold-1 (1–4) are suppressed above school level.
        'threshold' => 5,
    ],

    // Prompt 18 (ADR 0023; §12, §12.5, D-29–D-32). No price is held here or anywhere in code (D-32, EV-11).
    'sms' => [
        // D18-3 (Q-061): one segment holds 160 GSM-7 / 70 Unicode characters (§12.5); a longer message is split into
        // segments of 153 / 67 (carrier multipart headers), so credits are never under-reserved. Reviewed against the
        // Orange agreement (EV-10).
        'segment_size_gsm7' => 160,
        'segment_size_unicode' => 70,
        'multipart_size_gsm7' => 153,
        'multipart_size_unicode' => 67,
        // The longest message a sender may compose (segments), so one send cannot drain a balance by accident (D18-8).
        'max_segments' => 6,
        // Values platform administrators change on the SMS console (sms_settings); these are the defaults.
        'defaults' => [
            'emergency_allowance_credits' => 500, // D-31: per school per academic term
            'unusual_multiplier' => 3,            // D18-6, confirmed D18-8: a day above 3 × the 30-day daily average …
            'unusual_minimum' => 100,             // … and above 100 credits
        ],
        // SMS provider (§12.4). "fake" records messages and never reaches a phone; it is the only provider until the
        // Orange agreement and credentials exist (EV-10). "orange" is refused until then (OrangeSmsProvider).
        'provider' => env('ALT_SMS_PROVIDER', 'fake'),
        // D-30 / EV-10: refund credits automatically for messages the provider accepted but did not deliver, only once
        // the Orange agreement confirms AfroLandTech is not charged for them. Until then: listed for goodwill.
        'refund_undelivered_after_acceptance' => false,
        // Delivery-report webhook (signature verification): the shared secret comes from the environment only.
        'webhook_secret' => env('ALT_SMS_WEBHOOK_SECRET'),
        // §18.1 rate limiting per school on interactive sends: send requests per minute (D18-8).
        'sends_per_minute' => 20,
        // Queue retries (§12.3 "retry policy"): seconds between attempts [REC].
        'retry_backoff' => [30, 120, 600, 1800],
        // A reservation still open after this many hours with no message is released by sms:reconcile [REC].
        'stale_reservation_hours' => 24,
    ],

    // Prompt 18 (§12, ADR 0023). Web push (§12.1 priority 2): VAPID keys come from secrets/environment only; without
    // them the push channel reports "not configured" and nothing is sent. Delivery to devices is completed in Prompt 30.
    'push' => [
        'vapid_public_key' => env('ALT_VAPID_PUBLIC_KEY'),
        'vapid_private_key' => env('ALT_VAPID_PRIVATE_KEY'),
        'vapid_subject' => env('ALT_VAPID_SUBJECT', 'mailto:support@afrolandtech.invalid'),
        // The only hosts the server sends push messages to (security review H1: no request to internal hosts). The
        // browser push services of Chrome/Edge (FCM), Firefox (Mozilla autopush), Windows (WNS) and Safari (Apple). [REC]
        'allowed_hosts' => ['fcm.googleapis.com', '*.push.services.mozilla.com', '*.notify.windows.com', 'web.push.apple.com', '*.push.apple.com'],
    ],

    // Prompt 09 (§30, ADR 0012). Dashboard placeholder widgets ("Coming in Prompt NN") are a developer aid: shown only
    // when this is on AND the environment is local or testing (WidgetVisibility::placeholdersEnabled); it has no effect
    // anywhere else. Default: on in local only.
    'ui' => [
        'dev_placeholders' => (bool) env('ALT_UI_DEV_PLACEHOLDERS', env('APP_ENV') === 'local'),
    ],
];
