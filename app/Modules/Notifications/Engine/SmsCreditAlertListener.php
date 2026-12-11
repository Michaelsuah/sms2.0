<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Engine;

use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Recipients\RecipientSpec;
use App\Modules\SmsCredits\Alerts\SmsAlerts;
use App\Modules\SmsCredits\Events\EmergencyCreditsUsed;
use App\Modules\SmsCredits\Events\LowBalanceReached;
use App\Modules\SmsCredits\Events\PlatformBalanceNegative;
use App\Modules\SmsCredits\Models\SmsAlert;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantKey;
use Carbon\CarbonImmutable;

/**
 * Turns ledger events into alerts and notices (§12.5; D-31 "generates an audit record, notifies AfroLandTech and the
 * school's authorized administrator"; D18-2, D18-6). School notices go to holders of sms.credits_view; AfroLandTech
 * notices to holders of sms.allocate or sms.view. Notices never block the send that caused them (NOT-01).
 */
final class SmsCreditAlertListener
{
    public const PLATFORM_RECIPIENTS = ['sms.allocate', 'sms.view'];

    public function __construct(private readonly NotificationEngine $engine, private readonly SmsAlerts $alerts, private readonly AuditLogger $audit) {}

    public function emergency(EmergencyCreditsUsed $event): void
    {
        $this->safely(function () use ($event) {
            $tenant = Tenant::query()->find($event->tenantId);
            $this->audit->record('sms.emergency_used', null, after: ['quantity' => $event->quantity, 'term' => $event->termKey, 'used_in_term' => $event->usedInTerm,
                'allowance' => $event->allowance, 'balance_after' => $event->balanceAfter, 'message' => $event->messageRef], domain: AuditDomain::Platform,
                tenant: $tenant !== null ? TenantKey::tryFrom((string) $tenant->key) : null, actor: AuditActor::system('Notification Engine'));
            $values = ['quantity' => $event->quantity, 'term' => $event->termLabel, 'used' => $event->usedInTerm, 'allowance' => $event->allowance, 'balance' => $event->balanceAfter];
            $this->alerts->raise(SmsAlert::EMERGENCY, $event->tenantId, 'emergency:'.$event->messageRef, $values);
            if ($tenant !== null) {
                $this->engine->raiseFor($tenant, new NotificationRequest(NotificationTypes::SMS_EMERGENCY_USED, [RecipientSpec::group('holders', ['permissions' => ['sms.credits_view']])],
                    'sms', $values, idempotencyKey: 'emergency-used:'.$event->messageRef, sourceType: 'sms_message', sourceId: $event->messageRef));
            }
            $this->engine->raise(new NotificationRequest(NotificationTypes::SMS_PLATFORM_ALERT, [RecipientSpec::group('holders', ['permissions' => self::PLATFORM_RECIPIENTS])], 'sms',
                ['title' => 'Emergency SMS beyond a school balance', 'message' => "A school used {$event->quantity} emergency credits beyond its balance in {$event->termLabel} ({$event->usedInTerm} of {$event->allowance} this term). Its balance is now {$event->balanceAfter}. See the SMS credits console."],
                idempotencyKey: 'emergency-used:'.$event->messageRef));
        });
    }

    public function lowBalance(LowBalanceReached $event): void
    {
        $this->safely(function () use ($event) {
            $alert = $this->alerts->raise(SmsAlert::LOW_BALANCE, $event->tenantId, 'low:'.$event->tenantId.':'.CarbonImmutable::now()->toDateString(),
                ['balance' => $event->balance, 'threshold' => $event->threshold]);
            $tenant = Tenant::query()->find($event->tenantId);
            if ($alert !== null && $tenant !== null) {
                $this->engine->raiseFor($tenant, new NotificationRequest(NotificationTypes::SMS_LOW_BALANCE, [RecipientSpec::group('holders', ['permissions' => ['sms.credits_view']])], 'sms',
                    ['balance' => $event->balance, 'threshold' => $event->threshold], idempotencyKey: 'low-balance:'.$alert->id));
            }
        });
    }

    public function platformNegative(PlatformBalanceNegative $event): void
    {
        $this->safely(function () use ($event) {
            $alert = $this->alerts->raise(SmsAlert::PLATFORM_NEGATIVE, null, 'platform-negative:'.CarbonImmutable::now()->toDateString(), ['balance' => $event->balance]);
            if ($alert !== null) {
                $this->engine->raise(new NotificationRequest(NotificationTypes::SMS_PLATFORM_ALERT, [RecipientSpec::group('holders', ['permissions' => self::PLATFORM_RECIPIENTS])], 'sms',
                    ['title' => 'The platform SMS account is below zero', 'message' => "Security SMS took the AfroLandTech platform SMS account to {$event->balance} credits (they are never refused, D18-2). Allocate platform credits on the SMS credits console."],
                    idempotencyKey: 'platform-negative:'.$alert->id));
            }
        });
    }

    /** A notice or alert never breaks the send that caused it (NOT-01). */
    private function safely(\Closure $work): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
