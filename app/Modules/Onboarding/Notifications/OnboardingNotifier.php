<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Notifications;

use App\Modules\Onboarding\Models\OnboardingRecord;

/**
 * Onboarding status notices to the applicant contact (§12.6 "onboarding application received and status changes to
 * the applicant contact", §15.7). Bound to the Notification Engine (Prompt 18, EngineOnboardingNotifier): email and
 * SMS to the contact on the application, charged to the AfroLandTech platform account. Notices never block or roll
 * back the onboarding action (NOT-01).
 */
interface OnboardingNotifier
{
    public const RECEIVED = 'received';

    public const UNDER_REVIEW = 'under_review';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public const PROVISIONED = 'provisioned';

    public function statusChanged(OnboardingRecord $record, string $event): void;
}
