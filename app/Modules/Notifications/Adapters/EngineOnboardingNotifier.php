<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Adapters;

use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Engine\NotificationRequest;
use App\Modules\Notifications\Recipients\RecipientSpec;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Modules\Onboarding\Notifications\OnboardingNotifier;

/**
 * Onboarding status notices to the applicant (§15.7, D12-3), now through the Notification Engine (Prompt 18). The
 * applicant has no account yet, so the notice goes to the contact on the application (the administrator, else the
 * principal) by email and SMS, charged to the AfroLandTech platform account (D18-2). One notice per record and event.
 */
final class EngineOnboardingNotifier implements OnboardingNotifier
{
    /** @var list<array{reference: string, event: string}> */
    private array $sent = [];

    public function __construct(private readonly NotificationEngine $engine) {}

    public function statusChanged(OnboardingRecord $record, string $event): void
    {
        $this->sent[] = ['reference' => $record->reference, 'event' => $event];
        $this->sent = array_slice($this->sent, -100); // a long-running worker never grows this without bound

        $name = $record->admin_name ?? $record->principal_name;
        $email = $record->admin_email ?? $record->principal_email;
        $phone = $record->admin_phone ?? $record->principal_phone;
        if ($name === null || ($email === null && $phone === null)) {
            return;
        }

        $this->engine->raise(new NotificationRequest(NotificationTypes::ONBOARDING_STATUS, [RecipientSpec::contact($name, $email, $phone)], 'onboarding',
            ['reference' => $record->reference, 'message' => self::message($event, $record->school_name)],
            idempotencyKey: 'onboarding:'.$record->id.':'.$event, sourceType: 'onboarding_record', sourceId: $record->id));
    }

    public static function message(string $event, string $school): string
    {
        return match ($event) {
            self::RECEIVED => "We received the application for {$school}.",
            self::UNDER_REVIEW => "The application for {$school} is being reviewed.",
            self::APPROVED => "The application for {$school} is approved. We are setting up the school.",
            self::DECLINED => "The application for {$school} was not approved. We will contact you with the reason.",
            self::PROVISIONED => "{$school} is ready. Check your email for the sign-in invitation.",
            default => "The application for {$school} has changed.",
        };
    }

    /** @return list<array{reference: string, event: string}> */
    public function sent(): array
    {
        return $this->sent;
    }
}
