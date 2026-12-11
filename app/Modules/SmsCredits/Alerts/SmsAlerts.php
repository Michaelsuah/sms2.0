<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Alerts;

use App\Modules\SmsCredits\Models\SmsAlert;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Records SMS alerts for AfroLandTech (§12.5 "low-balance and unusual-consumption alerts", D-31 emergency use, D18-2
 * platform account below zero). One alert per dedupe key, so a busy day raises one alert, not hundreds. Returns null
 * when the alert already exists (the caller then sends no second notice).
 */
final class SmsAlerts
{
    /** @param array<string, int|string|null> $details quantities and labels only */
    public function raise(string $kind, ?string $tenantId, string $dedupeKey, array $details): ?SmsAlert
    {
        if (SmsAlert::query()->where('dedupe_key', $dedupeKey)->exists()) {
            return null;
        }
        try {
            $alert = new SmsAlert;
            $alert->forceFill(['kind' => $kind, 'tenant_id' => $tenantId, 'dedupe_key' => mb_substr($dedupeKey, 0, 120),
                'details' => $details, 'raised_at' => CarbonImmutable::now()])->save();

            return $alert;
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
