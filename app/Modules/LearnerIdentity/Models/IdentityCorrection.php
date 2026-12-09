<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A correction, merge or unmerge of learner identities (§10.2.2 G, D-60 row 3). A school asks (requested); a holder of
 * learner_identity.manage proposes it (the maker, approval request opened); a second holder approves (the checker) and
 * the change is executed with the approved payload. Before and after values are kept.
 *
 * @property string $id
 * @property string $kind correction | merge | unmerge
 * @property string $status requested | proposed | executed | rejected | dismissed | expired | withdrawn
 * @property string $learner_id
 * @property string|null $other_learner_id
 * @property string|null $merge_event_id
 * @property string|null $review_item_id
 * @property string|null $requested_by_tenant_id
 * @property string|null $requested_by_school_user
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string $reason
 * @property string $evidence
 * @property string|null $approval_request_id
 * @property string|null $proposed_by
 * @property string|null $executed_by
 * @property CarbonImmutable|null $executed_at
 * @property string|null $decision_reason
 * @property CarbonImmutable $created_at
 */
final class IdentityCorrection extends CentralModel
{
    public const CORRECTION = 'correction';

    public const MERGE = 'merge';

    public const UNMERGE = 'unmerge';

    public const REQUESTED = 'requested';

    public const PROPOSED = 'proposed';

    public const EXECUTED = 'executed';

    public const REJECTED = 'rejected';

    public const DISMISSED = 'dismissed';

    /** The approval request expired before anyone decided it (review C16-2). */
    public const EXPIRED = 'expired';

    /** The proposer took it back before a decision (review C16-2). */
    public const WITHDRAWN = 'withdrawn';

    protected $table = 'identity_corrections';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'executed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Learner, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(Learner::class, 'learner_id');
    }

    /** @return BelongsTo<Learner, $this> */
    public function other(): BelongsTo
    {
        return $this->belongsTo(Learner::class, 'other_learner_id');
    }
}
