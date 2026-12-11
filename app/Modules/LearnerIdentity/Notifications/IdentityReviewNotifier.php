<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Notifications;

use App\Modules\LearnerIdentity\Models\IdentityCorrection;
use App\Modules\LearnerIdentity\Models\IdentityReviewItem;

/**
 * Notices to authorized identity reviewers (§12.6 "possible-duplicate review requests to authorized identity
 * reviewers", §10.2.2 C). Bound to the Notification Engine (Prompt 18, EngineIdentityReviewNotifier): in-app and
 * email to holders of learner_identity.review, with the item id only. The platform dashboard counts open reviews. A notice never blocks or rolls back a registration (NOT-01).
 */
interface IdentityReviewNotifier
{
    public function possibleDuplicate(IdentityReviewItem $item): void;

    public function changeRequested(IdentityCorrection $correction): void;
}
