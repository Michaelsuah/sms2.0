<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * One call of the matcher (§10.2.2 C). Keeps a hash of the fields, never the fields themselves. Candidates are stored
 * under opaque one-time references, so the school never receives another learner's identifiers.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $requested_by
 * @property string $fields_hash
 * @property array<string, array{learner: string, strength: string, reasons: list<string>}> $candidates
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $consumed_at
 * @property CarbonImmutable $created_at
 */
final class IdentityMatchRequest extends CentralModel
{
    protected $table = 'identity_match_requests';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['candidates' => 'array', 'expires_at' => 'immutable_datetime', 'consumed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
