<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Notifications;

use App\Modules\LearnerIdentity\Models\IdentityCorrection;
use App\Modules\LearnerIdentity\Models\IdentityReviewItem;
use Illuminate\Support\Facades\Log;

/** Interim notifier until Prompt 18: records the event with record ids only (no names, no dates of birth). */
final class LogIdentityReviewNotifier implements IdentityReviewNotifier
{
    public function possibleDuplicate(IdentityReviewItem $item): void
    {
        Log::info('learner_identity.review_requested', ['review_item' => $item->id]);
    }

    public function changeRequested(IdentityCorrection $correction): void
    {
        Log::info('learner_identity.change_requested', ['correction' => $correction->id, 'kind' => $correction->kind]);
    }
}
