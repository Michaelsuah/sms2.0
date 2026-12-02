<?php

declare(strict_types=1);

namespace App\Modules\Registry\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A school's administrative district for a period (D-39, GEO-03): effective_from … effective_to (inclusive; null =
 * current). Written only by RegisterSchool and ReassignSchoolDistrict; history is never deleted. The only change ever
 * made to a saved row is closing it (setting effective_to).
 *
 * @property string $id
 * @property string $school_id
 * @property string $district_id
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property string|null $changed_by
 * @property string $reason
 * @property string|null $supporting_reference
 * @property CarbonImmutable $created_at
 * @property-read District $district
 * @property-read School $school
 */
final class SchoolDistrictAssignment extends CentralModel
{
    protected $table = 'school_district_assignments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_from' => 'immutable_date', 'effective_to' => 'immutable_date', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        self::updating(function (self $row) {
            $changed = array_keys($row->getDirty());
            if (array_diff($changed, ['effective_to', 'updated_at']) !== [] || $row->getOriginal('effective_to') !== null) {
                throw new LogicException('District assignment history is append-only: only an open assignment can be closed (D-39).');
            }
        });
        self::deleting(fn () => throw new LogicException('District assignment history is never deleted (D-39).'));
    }

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function coversDay(CarbonImmutable $day): bool
    {
        $day = $day->startOfDay();

        return $this->effective_from->lte($day) && ($this->effective_to === null || $this->effective_to->gte($day));
    }
}
