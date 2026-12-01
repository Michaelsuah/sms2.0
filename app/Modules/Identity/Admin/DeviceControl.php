<?php

declare(strict_types=1);

namespace App\Modules\Identity\Admin;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Identity\Devices\DeviceRegistry;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\DeviceStatus;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantKey;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Blocking, unblocking and revoking one device (§14.6.3). Enforcement is in EnsureDeviceAllowed and at sign-in; the
 * platform console comes in Prompt 30. Requires a reason; recorded in the device status history and the platform
 * audit log (with the school as a reference).
 *
 * Authority (Prompt 07, ADR 0010): a platform user holding devices.control (any school, §8.4), or a school staff user
 * holding the segregated school permission devices.revoke for a device of their OWN school's users (§8.4 "own users'
 * devices only, where permitted", Q-076). Both are segregated: never part of an administrator template (§16.2).
 */
final class DeviceControl
{
    public function __construct(
        private readonly DeviceRegistry $registry,
        private readonly AuditLogger $audit,
        private readonly Permissions $permissions,
    ) {}

    public function block(CentralUser|SchoolUser $actor, Device $device, string $reason): void
    {
        $this->change($actor, $device, DeviceStatus::Blocked, $reason);
    }

    public function unblock(CentralUser|SchoolUser $actor, Device $device, string $reason): void
    {
        $this->change($actor, $device, DeviceStatus::Active, $reason);
    }

    public function revoke(CentralUser|SchoolUser $actor, Device $device, string $reason): void
    {
        $this->change($actor, $device, DeviceStatus::Revoked, $reason);
    }

    private function change(CentralUser|SchoolUser $actor, Device $device, DeviceStatus $to, string $reason): void
    {
        if (! $this->mayChange($actor, $device)) {
            throw new AuthorizationException('Only an authorized user can change a device status.');
        }

        $from = $device->status;
        $this->registry->changeStatus($device, $to, $reason, AuditActor::fromUser($actor));
        $tenantKey = $device->tenant_id === null ? null : Tenant::query()->find($device->tenant_id)?->key;

        if ($actor instanceof SchoolUser) {
            // Also in the school's own audit log: the school sees who acted on its users' devices.
            $this->audit->record('device.status_changed', $device, before: ['status' => $from->value], after: ['status' => $to->value],
                reason: $reason, domain: AuditDomain::School, actor: AuditActor::fromUser($actor));
        }

        $this->audit->record('device.status_changed', $device, before: ['status' => $from->value], after: ['status' => $to->value],
            reason: $reason, domain: AuditDomain::Platform, tenant: $tenantKey === null ? null : new TenantKey($tenantKey),
            actor: AuditActor::fromUser($actor));
    }

    public function mayChange(CentralUser|SchoolUser $actor, Device $device): bool
    {
        if ($actor->isSuspended()) {
            return false;
        }

        if ($actor instanceof CentralUser) {
            return $actor->domain === 'platform' && $this->permissions->has($actor, 'devices.control');
        }

        // A school user acts only on devices of their own school's users, inside that school (TEN-03), and never on
        // the devices of someone at a higher administration level (D6-2 "same or higher"; security review S7-7).
        if ($actor->user_type !== 'staff' || $device->tenant_id === null || $device->tenant_id !== $actor->tenantId()
            || $device->domain !== 'school' || ! $this->permissions->has($actor, 'devices.revoke')) {
            return false;
        }

        $owner = SchoolUser::query()->where('opaque_ref', $device->user_ref)->first();
        $levels = app(IdentityAdministration::class);

        return $owner !== null && ($levels->adminLevel($actor) ?? 0) >= ($levels->adminLevel($owner) ?? 0);
    }
}
