<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Models;

use App\Support\Audit\AppendOnly;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * Append-only history of merges and unmerges (§10.2.2 G). `moved` lists every registration, external identifier and
 * name variation the merge moved, so an unmerge can restore exactly that. Protected by database triggers too.
 *
 * @property string $id
 * @property string $kind merge | unmerge
 * @property string $survivor_learner_id
 * @property string $merged_learner_id
 * @property string|null $reverses_event_id
 * @property string $correction_id
 * @property array{registrations: list<string>, external_ids: list<string>, variations: list<string>, review_items?: list<string>} $moved
 * @property list<string> $tenants
 * @property string $performed_by
 * @property string $approved_by
 * @property CarbonImmutable $occurred_at
 */
final class IdentityMergeEvent extends CentralModel
{
    use AppendOnly;

    protected $table = 'identity_merge_events';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['moved' => 'array', 'tenants' => 'array', 'occurred_at' => 'immutable_datetime'];
    }
}
