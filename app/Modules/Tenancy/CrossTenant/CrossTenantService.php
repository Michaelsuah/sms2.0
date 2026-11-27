<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\CrossTenant;

use App\Modules\Tenancy\Models\TenantStatus;

/**
 * The code-level allow-list of services that may read a school database other than the current one (TEN-11,
 * §9.2.1 "Cross-school access rule", §18.1). There are exactly four. Adding a fifth needs an approved AfroLandTech
 * decision (rule 10-tenancy); tests/Acceptance/Prompt05/Ac5CrossTenantAllowListTest.php fails if the list changes.
 *
 * Each service declares the school tables and columns it may read. A table that is not declared cannot be read.
 * The lists start empty, so every service is fail-closed until the prompt that builds it declares its fields:
 * the declared fields must stay within §9.2.1 (identity matching fields only, one packet per code, defined
 * indicators only, subscription records only).
 */
enum CrossTenantService: string
{
    /** One transfer packet per valid code (§10.9.5). Fields declared in Prompt 28. */
    case TransferVerification = 'transfer_verification';
    /** Identity matching fields only (§10.2.2 C). Fields declared in Prompt 16. */
    case LearnerIdentity = 'learner_identity';
    /** Defined indicators only, into aggregated snapshots (§17.3). Fields declared in Prompts 34/37. */
    case ReportingAggregation = 'reporting_aggregation';
    /** Subscription records only (§13.13). Fields declared in Prompt 26. */
    case SubscriptionSync = 'subscription_sync';

    /**
     * School tables this service may read, with the columns allowed in each.
     *
     * @return array<string, list<string>>
     */
    public function readable(): array
    {
        return match ($this) {
            self::TransferVerification => [],
            self::LearnerIdentity => [],
            self::ReportingAggregation => [],
            self::SubscriptionSync => [],
        };
    }

    /**
     * Tenant statuses in which the service may open the school (ADR 0008, implementation recommendation).
     * Transfer codes issued before cancellation stay verifiable through grace and retention (D-27, §9.10.6).
     */
    public function allowsTenant(TenantStatus $status): bool
    {
        return match ($this) {
            self::TransferVerification => in_array($status, [TenantStatus::Active, TenantStatus::CancellationRequested, TenantStatus::Suspended, TenantStatus::Archived], true),
            self::LearnerIdentity, self::SubscriptionSync => in_array($status, [TenantStatus::Active, TenantStatus::CancellationRequested, TenantStatus::Suspended], true),
            self::ReportingAggregation => $status->allowsNormalAccess(),
        };
    }

    /** @param list<string> $columns */
    public function mayRead(string $table, array $columns): bool
    {
        $allowed = $this->readable()[$table] ?? null;

        return $allowed !== null && $columns !== [] && array_diff($columns, $allowed) === [];
    }
}
