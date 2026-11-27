<?php

declare(strict_types=1);

namespace App\Modules\Identity\Devices;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\DeviceStatus;
use App\Modules\Identity\Models\DeviceStatusChange;
use App\Support\Audit\AuditActor;
use Carbon\CarbonImmutable;

/**
 * The central device registry (§14.6.1, AUT-04). A device is one installation of one user: registered at the first
 * sign-in from that installation, touched on later activity, and refused at its next server contact once Blocked
 * or Revoked (§14.6.3). The user is referenced only by their opaque reference.
 */
final class DeviceRegistry
{
    public function find(Identity $user, string $installationId): ?Device
    {
        return Device::query()->where('installation_id', $installationId)->where('user_ref', $user->opaqueRef())->first();
    }

    /** Registers the installation on first sign-in, or counts a new session on a known one. */
    public function register(Identity $user, DeviceInfo $info): Device
    {
        $now = CarbonImmutable::now('UTC');
        $device = $this->find($user, $info->installationId);
        $fields = [
            'device_type' => $info->agent->deviceType,
            'os_name' => $info->agent->osName,
            'os_version' => $info->agent->osVersion,
            'browser_name' => $info->agent->browserName,
            'browser_version' => $info->agent->browserVersion,
            'mode' => $info->mode,
            'app_version' => $info->appVersion,
        ];

        if ($device === null) {
            $device = Device::query()->create([
                ...$fields,
                'installation_id' => $info->installationId,
                'user_ref' => $user->opaqueRef(),
                'tenant_id' => $user->schoolTenantId(),
                'domain' => $user->authGuard()->domain(),
                'first_seen_at' => $now,
                'last_activity_at' => $now,
                'last_active_on' => $now->toDateString(),
                'active_days' => 1,
                'sessions_count' => 1,
                'status' => DeviceStatus::Active,
            ]);
            DeviceStatusChange::query()->create([
                'device_id' => $device->id, 'from_status' => null, 'to_status' => DeviceStatus::Active,
                'reason' => 'Registered at first sign-in', 'actor_type' => 'system', 'actor_id' => null, 'changed_at' => $now,
            ]);

            return $device;
        }

        $device->forceFill([...$fields, 'sessions_count' => $device->sessions_count + 1]);
        $this->touch($device, force: true);

        return $device;
    }

    /** Updates last activity and active days, at most once per configured interval. */
    public function touch(Device $device, bool $force = false): void
    {
        $now = CarbonImmutable::now('UTC');

        if (! $force && $now->getTimestamp() - $device->last_activity_at->getTimestamp() < (int) config('alt.auth.devices.touch_interval_seconds')) {
            return;
        }

        $newDay = $device->last_active_on === null || ! $device->last_active_on->isSameDay($now);
        $device->forceFill([
            'last_activity_at' => $now,
            'last_active_on' => $now->toDateString(),
            'active_days' => $device->active_days + ($newDay ? 1 : 0),
        ])->save();
    }

    /**
     * Changes the status with a mandatory reason and records it in the status history (§14.6.3). Revoked is final.
     */
    public function changeStatus(Device $device, DeviceStatus $to, string $reason, AuditActor $actor): void
    {
        if (trim($reason) === '') {
            throw new \InvalidArgumentException('A reason is required to change a device status.');
        }

        if ($device->status === DeviceStatus::Revoked) {
            throw new \LogicException('A revoked device cannot change status; it must register again as a new installation.');
        }

        $from = $device->status;
        $device->forceFill(['status' => $to])->save();
        DeviceStatusChange::query()->create([
            'device_id' => $device->id, 'from_status' => $from, 'to_status' => $to, 'reason' => $reason,
            'actor_type' => $actor->type, 'actor_id' => $actor->id, 'changed_at' => CarbonImmutable::now('UTC'),
        ]);
    }
}
