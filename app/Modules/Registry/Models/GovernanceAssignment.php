<?php

declare(strict_types=1);

namespace App\Modules\Registry\Models;

use App\Modules\Authorization\Geo\GeoLevel;
use App\Modules\Identity\Models\CentralUser;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A governance assignment (§8.6.4, GOV-01): Principal of a school, DEO of a district, County Education Officer of a
 * county, or Ministry level. Written only by GovernanceAssignments; every event is appended to
 * governance_assignment_history. The only later change is ending it (effective_to and the ended_* fields).
 * Never deleted: reports keep the identity of the officer who acted (§8.6.4).
 *
 * @property string $id
 * @property string $central_user_id
 * @property GovernanceRole $role
 * @property GeoLevel $level
 * @property string|null $school_id
 * @property string|null $district_id
 * @property string|null $county_id
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property bool $is_acting
 * @property string|null $assigned_by
 * @property string $reason
 * @property string|null $authorization_reference
 * @property CarbonImmutable|null $ended_at
 * @property string|null $ended_by
 * @property string|null $end_reason
 * @property CarbonImmutable $created_at
 * @property-read CentralUser $user
 * @property-read School|null $school
 * @property-read District|null $district
 * @property-read County|null $county
 */
final class GovernanceAssignment extends CentralModel
{
    protected $table = 'governance_assignments';

    protected $guarded = ['id'];

    /** Fields an end may change; everything else is fixed once saved. */
    private const ENDING_FIELDS = ['effective_to', 'ended_at', 'ended_by', 'end_reason', 'updated_at'];

    protected function casts(): array
    {
        return [
            'role' => GovernanceRole::class,
            'level' => GeoLevel::class,
            'effective_from' => 'immutable_date',
            'effective_to' => 'immutable_date',
            'is_acting' => 'boolean',
            'ended_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        self::updating(function (self $row) {
            if ($row->getOriginal('ended_at') !== null) {
                throw new LogicException('An ended governance assignment is never changed again (§8.6.4).');
            }
            if (array_diff(array_keys($row->getDirty()), self::ENDING_FIELDS) !== []) {
                throw new LogicException('A governance assignment is never edited: end it and start a new one (§8.6.4).');
            }
        });
        self::deleting(fn () => throw new LogicException('Governance assignments are never deleted (§8.6.4).'));
    }

    /** @return BelongsTo<CentralUser, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(CentralUser::class, 'central_user_id');
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /** @return BelongsTo<County, $this> */
    public function county(): BelongsTo
    {
        return $this->belongsTo(County::class);
    }

    public function activeOn(CarbonImmutable $day): bool
    {
        $day = $day->startOfDay();

        return $this->effective_from->lte($day) && ($this->effective_to === null || $this->effective_to->gte($day));
    }

    public function targetLabel(): string
    {
        return match ($this->level) {
            GeoLevel::School => $this->school?->label() ?? '—',
            GeoLevel::District => $this->district?->label() ?? '—',
            GeoLevel::County => $this->county?->label() ?? '—',
            GeoLevel::National => 'National',
        };
    }
}
