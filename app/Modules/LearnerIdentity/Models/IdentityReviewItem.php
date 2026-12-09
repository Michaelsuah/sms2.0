<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A possible duplicate that was not confirmed at registration, waiting for an identity reviewer (§10.2.2 C, §16.1.1).
 *
 * @property string $id
 * @property string $learner_id
 * @property string $candidate_learner_id
 * @property list<string> $reasons
 * @property string $tenant_id
 * @property string|null $match_request_id
 * @property string $status open | dismissed | merge_proposed | merged
 * @property string|null $outcome_reason
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $created_at
 */
final class IdentityReviewItem extends CentralModel
{
    public const OPEN = 'open';

    public const DISMISSED = 'dismissed';

    public const MERGE_PROPOSED = 'merge_proposed';

    public const MERGED = 'merged';

    protected $table = 'identity_review_queue';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reasons' => 'array', 'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Learner, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(Learner::class, 'learner_id');
    }

    /** @return BelongsTo<Learner, $this> */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Learner::class, 'candidate_learner_id');
    }
}
