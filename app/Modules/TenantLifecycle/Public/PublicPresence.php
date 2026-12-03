<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Public;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Publication\Publisher;
use Carbon\CarbonImmutable;

/**
 * D-22 (§15.6, §9.10.6, OFF-07): when a school reaches Cancelled its public website and microsite go offline (a neutral
 * holding/status page) and its directory listing turns Inactive, in the SAME transaction as the status change. Its
 * publications are withdrawn but kept (PublicationStatus::Suspended), so reactivation (D-23) restores the approved
 * profile and website unchanged. Public pages (Prompt 33) read state() and the publication store, nothing else.
 *
 * Convention for Prompt 33: a school's publications use subject_type "school" and subject_id = its school code.
 */
final class PublicPresence
{
    public const SUBJECT_TYPE = 'school';

    public const ONLINE = 'online';

    public const HOLDING = 'holding';

    public const LISTED = 'listed';

    public const INACTIVE = 'inactive';

    /** The directory wording required by §9.10.6 / §15.6. */
    public const INACTIVE_LABEL = 'Not currently active on the AfroLandTech platform';

    public function __construct(private readonly Publisher $publisher, private readonly AuditLogger $audit) {}

    /** Call inside the transaction that moves the school to Cancelled. Returns the number of publications withdrawn. */
    public function deactivate(Tenant $tenant, AuditActor $actor): int
    {
        $tenant->forceFill(['website_status' => self::HOLDING, 'directory_status' => self::INACTIVE, 'public_status_changed_at' => CarbonImmutable::now('UTC')])->save();
        $withdrawn = $tenant->school_code === null ? 0
            : $this->publisher->suspendSubject(self::SUBJECT_TYPE, $tenant->school_code, $actor, 'School cancelled: website offline, directory listing inactive (D-22)');
        $this->audit->record('tenant.public_deactivated', $tenant, after: ['website' => self::HOLDING, 'directory' => self::INACTIVE, 'publications_withdrawn' => $withdrawn], tenant: $tenant->tenantKey(), actor: $actor);

        return $withdrawn;
    }

    /** Reactivation (D-23, §15.6): the approved profile and website come back exactly as they were. */
    public function restore(Tenant $tenant, AuditActor $actor): int
    {
        if ($tenant->website_status === self::ONLINE && $tenant->directory_status === self::LISTED) {
            return 0;
        }

        $tenant->forceFill(['website_status' => self::ONLINE, 'directory_status' => self::LISTED, 'public_status_changed_at' => CarbonImmutable::now('UTC')])->save();
        $restored = $tenant->school_code === null ? 0
            : $this->publisher->restoreSubject(self::SUBJECT_TYPE, $tenant->school_code, $actor, 'School reactivated: approved profile and website restored (D-22, D-23)');
        $this->audit->record('tenant.public_restored', $tenant, after: ['website' => self::ONLINE, 'directory' => self::LISTED, 'publications_restored' => $restored], tenant: $tenant->tenantKey(), actor: $actor);

        return $restored;
    }

    /**
     * What public pages show for a school code (Prompt 33 renders it). Unknown codes and deleted schools give the
     * same neutral answer as cancelled ones: nothing about the school's operations is shown.
     *
     * @return array{website: string, directory: string, label: string|null}
     */
    public function state(string $schoolCode): array
    {
        $tenant = Tenant::query()->where('school_code', $schoolCode)->first(['website_status', 'directory_status']);
        $website = $tenant->website_status ?? self::HOLDING;
        $directory = $tenant->directory_status ?? self::INACTIVE;

        return ['website' => $website, 'directory' => $directory, 'label' => $directory === self::INACTIVE ? self::INACTIVE_LABEL : null];
    }
}
