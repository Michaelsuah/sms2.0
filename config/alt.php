<?php

declare(strict_types=1);
use App\Modules\Tenancy\TenancyServiceProvider;

/*
| AfroLandTech platform-standard values (Prompt 04 task 11, ADRs 0004–0007).
|
| This file holds values that the architecture fixes for the whole platform, and technical defaults recorded as
| implementation recommendations in the ADRs. It NEVER holds prices, fees, exchange rates, provider terms or other
| commercial values. Those are database configuration entered by AfroLandTech (Prompts 18 and 26, D-32, D-34, EV-11).
*/

return [

    // Module service providers (ADR 0004). Each module under app/Modules/<Module>/ registers its provider here.
    'modules' => [
        TenancyServiceProvider::class,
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
        // Default seeders run on every new school database: roles and permissions (Prompt 07), academic defaults
        // (Prompt 15). Each class has a run() method and runs inside the school's resolved context.
        'seeders' => [],
        // ADR 0008 [REC]: AUZ-05 support access is time-limited. Technical defaults, not product decisions.
        'support_access_default_minutes' => 30,
        'support_access_max_minutes' => 120,
        // Production guard for tenants:migrate (rule 8). Prompt 43 fixes the record format.
        'deployment_authorizations_path' => 'docs/decisions/deployments',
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

    'sms' => [
        // §12.4: characters per segment (GSM-7 / Unicode). Used by the Notification Engine (Prompt 18).
        'segment_size_gsm7' => 160,
        'segment_size_unicode' => 70,
    ],

];
