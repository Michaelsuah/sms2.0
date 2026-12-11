<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Adapters;

use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Engine\NotificationRequest;
use App\Modules\Notifications\Recipients\RecipientSpec;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\TenantLifecycle\Models\LifecycleNotice;
use App\Modules\TenantLifecycle\Notifications\LifecycleNotifier;

/**
 * School account and data notices (D-24, D-46, §9.10.5) through the Notification Engine (Prompt 18): to the school's
 * administrators and principal, recorded inside the school with the Offboarding purpose so a Suspended or Archived
 * school still gets them. A deleted school has no database left, so nothing is sent for "deleted". The notice row keeps
 * external_delivery = pending_engine (handed to the engine); delivery status is tracked by the engine (§12.3).
 */
final class EngineLifecycleNotifier implements LifecycleNotifier
{
    /** @var list<array{notice: string, stage: string}> */
    private array $handed = [];

    public function __construct(private readonly NotificationEngine $engine) {}

    public function deliver(LifecycleNotice $notice): void
    {
        if ($notice->external_delivery === 'suppressed' || $notice->stage === 'deleted') {
            return;
        }
        $tenant = Tenant::query()->find($notice->tenant_id);
        if ($tenant === null) {
            return;
        }
        $message = $notice->title().'. Sign in to AfroLandTech SMS 2.0 and open "Account and data" to read the details and what you can do.';
        if ($notice->export_offered) {
            $message .= ' You can ask for a full export of your school\'s records there.';
        }
        $this->engine->raiseFor($tenant, new NotificationRequest(NotificationTypes::LIFECYCLE_NOTICE, [RecipientSpec::group('holders', ['roles' => LifecycleNotice::AUDIENCE])],
            'lifecycle', ['title' => $notice->title(), 'message' => $message], idempotencyKey: 'lifecycle:'.$notice->id,
            sourceType: 'lifecycle_notice', sourceId: $notice->id), offboarding: true);
        $this->handed[] = ['notice' => $notice->id, 'stage' => $notice->stage];
        $this->handed = array_slice($this->handed, -100);
    }

    /** @return list<array{notice: string, stage: string}> */
    public function handed(): array
    {
        return $this->handed;
    }
}
