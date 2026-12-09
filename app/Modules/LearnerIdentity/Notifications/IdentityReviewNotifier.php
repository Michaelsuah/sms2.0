<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Notifications;

use App\Modules\LearnerIdentity\Models\IdentityCorrection;
use App\Modules\LearnerIdentity\Models\IdentityReviewItem;

/**
 * Notices to authorized identity reviewers (§12.6 "possible-duplicate review requests to authorized identity
 * reviewers", §10.2.2 C). The Notification Engine (Prompt 18) rebinds this contract; until then the bound
 * LogIdentityReviewNotifier delivers nothing and only records the event (same pattern as decision D12-3). The platform
 * dashboard counts open reviews. A notice never blocks or rolls back a registration (NOT-01).
 */
interface IdentityReviewNotifier
{
    public function possibleDuplicate(IdentityReviewItem $item): void;

    public function changeRequested(IdentityCorrection $correction): void;
}
