<?php

declare(strict_types=1);

namespace App\Modules\Identity\Admin;

use App\Modules\Identity\Devices\DeviceRegistry;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\DeviceStatus;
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
 * Interim authority until Prompt 07: a platform user holding a role with an admin_level (the "device control"
 * platform permission replaces it). School-side device control is a separate, explicitly granted school permission
 * (Q-076) and arrives with the permission catalog in Prompt 07.
 */
final class DeviceControl
{
    public function __construct(private readonly DeviceRegistry $registry, private readonly AuditLogger $audit) {}

    public function block(CentralUser $actor, Device $device, string $reason): void
    {
        $this->change($actor, $device, DeviceStatus::Blocked, $reason);
    }

    public function unblock(CentralUser $actor, Device $device, string $reason): void
    {
        $this->change($actor, $device, DeviceStatus::Active, $reason);
    }

    public function revoke(CentralUser $actor, Device $device, string $reason): void
    {
        $this->change($actor, $device, DeviceStatus::Revoked, $reason);
    }

    private function change(CentralUser $actor, Device $device, DeviceStatus $to, string $reason): void
    {
        if ($actor->domain !== 'platform' || $actor->isSuspended() || $actor->roles()->whereNotNull('admin_level')->doesntExist()) {
            throw new AuthorizationException('Only an authorized platform user can change a device status.');
        }

        $from = $device->status;
        $this->registry->changeStatus($device, $to, $reason, AuditActor::fromUser($actor));
        $tenantKey = $device->tenant_id === null ? null : Tenant::query()->find($device->tenant_id)?->key;

        $this->audit->record('device.status_changed', $device, before: ['status' => $from->value], after: ['status' => $to->value],
            reason: $reason, domain: AuditDomain::Platform, tenant: $tenantKey === null ? null : new TenantKey($tenantKey),
            actor: AuditActor::fromUser($actor));
    }
}
