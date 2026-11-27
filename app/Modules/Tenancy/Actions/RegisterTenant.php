<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\Tenancy\Models\TenantStatusChange;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantKey;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Creates a registry record (TEN-02). Prompt 12 calls this from the approved onboarding application (PLT-02); the
 * "tenants:provision" command calls it for local and development use only.
 */
final class RegisterTenant
{
    /** Lower-case letters, digits and single hyphens, 3–40 characters: safe in a database name and a path. */
    public const KEY_PATTERN = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/';

    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(string $key, ?string $planRef = null): Tenant
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1 || strlen($key) < 3 || strlen($key) > 40 || TenantKey::tryFrom($key) === null) {
            throw new InvalidArgumentException('A tenant key is 3–40 lower-case letters, digits and single hyphens, starting with a letter.');
        }

        return DB::connection('central')->transaction(function () use ($key, $planRef) {
            $tenant = new Tenant;
            $tenant->forceFill(['key' => $key, 'status' => TenantStatus::Active, 'plan_ref' => $planRef])->save();

            (new TenantStatusChange)->forceFill([
                'tenant_id' => $tenant->id,
                'from_status' => null,
                'to_status' => TenantStatus::Active,
                'reason' => 'Registered',
                'actor_type' => 'system',
                'changed_at' => CarbonImmutable::now('UTC'),
            ])->save();

            $this->audit->record('tenant.registered', $tenant, after: ['key' => $key, 'status' => TenantStatus::Active->value], domain: AuditDomain::Platform, tenant: $tenant->tenantKey());

            return $tenant;
        });
    }
}
