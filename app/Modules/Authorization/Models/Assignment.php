<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Models;

use App\Modules\Authorization\Scope\AssignmentType;
use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A dated school assignment (§10.3.1, §16.2, AUZ-03): class-subject, Class Sponsor or Assistant Sponsor, by academic
 * year. Access always follows the ACTIVE assignment; a mid-year change ends it (effective_to) and starts a new one.
 * Written by AssignmentService (Prompt 17 builds the screens and the class/subject/year tables).
 *
 * @property string $id
 * @property string $user_id
 * @property AssignmentType $type
 * @property string $academic_year_ref
 * @property string $class_ref
 * @property string|null $subject_ref
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 */
final class Assignment extends TenantModel
{
    protected $table = 'assignments';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @param Builder<self> $query */
    public function scopeActiveOn(Builder $query, CarbonImmutable $day): void
    {
        $date = $day->toDateString();
        $query->where('effective_from', '<=', $date)->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date));
    }

    /** @return HasMany<AssistantSponsorGrant, $this> */
    public function grants(): HasMany
    {
        return $this->hasMany(AssistantSponsorGrant::class, 'assignment_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => AssignmentType::class, 'effective_from' => 'immutable_date', 'effective_to' => 'immutable_date'];
    }
}
