<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Adapters;

use App\Modules\LearnerIdentity\Models\IdentityCorrection;
use App\Modules\LearnerIdentity\Models\IdentityReviewItem;
use App\Modules\LearnerIdentity\Notifications\IdentityReviewNotifier;
use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Engine\NotificationRequest;
use App\Modules\Notifications\Recipients\RecipientSpec;
use Illuminate\Support\Facades\Log;

/**
 * Learner identity review notices to AfroLandTech reviewers (§10.2.2, LID-02) through the Notification Engine. Only
 * the item id is sent: no learner name or detail leaves the review queue (§17.4).
 */
final class EngineIdentityReviewNotifier implements IdentityReviewNotifier
{
    public const REVIEWERS = ['learner_identity.review'];

    public function __construct(private readonly NotificationEngine $engine) {}

    public function possibleDuplicate(IdentityReviewItem $item): void
    {
        Log::info('learner_identity.review_requested', ['review_item' => $item->id]);
        $this->engine->raise(new NotificationRequest(NotificationTypes::IDENTITY_REVIEW, [RecipientSpec::group('holders', ['permissions' => self::REVIEWERS])],
            'learner_identity', ['item' => (string) $item->id], idempotencyKey: 'identity-review:'.$item->id, sourceType: 'identity_review_item', sourceId: (string) $item->id));
    }

    public function changeRequested(IdentityCorrection $correction): void
    {
        Log::info('learner_identity.change_requested', ['correction' => $correction->id, 'kind' => $correction->kind]);
        $this->engine->raise(new NotificationRequest(NotificationTypes::IDENTITY_CHANGE, [RecipientSpec::group('holders', ['permissions' => self::REVIEWERS])],
            'learner_identity', ['item' => (string) $correction->id, 'kind' => str_replace('_', ' ', (string) $correction->kind)],
            idempotencyKey: 'identity-change:'.$correction->id, sourceType: 'identity_correction', sourceId: (string) $correction->id));
    }
}
