<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Catalog;

/**
 * The never-deactivatable foundations (§8.7.4, §29.A.6, FEA-06). They are infrastructure, NOT catalog entries: they
 * have no row in `features`, no activation state and cannot be switched off. Permissions that belong to a foundation
 * name one of these keys as their feature key, and the feature gate always allows them (ADR 0011 §2).
 */
final class Foundations
{
    /** @var array<string, string> key => §29.A.6 foundation */
    public const KEYS = [
        'foundation.authentication' => 'Authentication (with MFA)',
        'foundation.authorization' => 'Authorization (roles, permissions, scopes, feature state)',
        'foundation.tenancy' => 'Tenant isolation and resolution',
        'foundation.audit' => 'Audit logging',
        'foundation.integrity' => 'Core data integrity (locking, immutability, idempotency)',
        'foundation.security' => 'Security controls (rate limiting, encryption, key management)',
        'foundation.backup' => 'Backup and recovery',
        'foundation.monitoring' => 'Monitoring',
        'foundation.pwa' => 'PWA platform capability',
        'foundation.files' => 'File storage abstraction',
    ];

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::KEYS);
    }
}
