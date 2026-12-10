<?php

declare(strict_types=1);

namespace App\Modules\ClassSponsors\Scope;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\Authorization\Scope\ActiveAssignment;
use App\Modules\Authorization\Scope\AssignmentType;
use App\Modules\Authorization\Scope\SchoolAssignments;
use App\Modules\Classes\Models\ClassSubjectAssignment;
use App\Modules\ClassSponsors\Models\ClassSponsorAssignment;
use App\Modules\ClassSponsors\Models\SponsorType;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffStatus;
use Carbon\CarbonImmutable;

/**
 * The real assignment scope source (Prompt 17; §10.3.1, §16.2; AUZ-03): the user's ACTIVE staff record, then its
 * class-subject and sponsor assignments active on the day, with an assistant's active grants. Everything is read from
 * the resolved school's database, so ids of another school never match. A person who left, or whose account is not
 * linked to a staff record, holds no assignment.
 *
 * Only assignments of an academic year that is not Closed and has not ended on the day give scope: a closed year is
 * history, and its teachers no longer see its learners or grade sheets (D17-5, security review S17-2).
 */
final class EloquentSchoolAssignments implements SchoolAssignments
{
    public function activeFor(SchoolUser $user, CarbonImmutable $on): array
    {
        $staffId = StaffMember::query()->where('user_id', $user->id)->where('status', StaffStatus::Active->value)->value('id');
        if (! is_string($staffId)) {
            return [];
        }

        // No scope from a Closed year or one that has ended (D17-5), read through the AcademicCalendar API (§9.11.6).
        $years = app(AcademicCalendar::class)->openYearIds($on);
        if ($years === []) {
            return [];
        }

        $out = [];
        foreach (ClassSubjectAssignment::query()->where('staff_id', $staffId)->whereIn('academic_year_id', $years)->activeOn($on)->get(['academic_year_id', 'class_section_id', 'subject_id']) as $a) {
            $out[] = new ActiveAssignment(AssignmentType::ClassSubject, $a->academic_year_id, $a->class_section_id, $a->subject_id);
        }
        $sponsorships = ClassSponsorAssignment::query()->where('staff_id', $staffId)->whereIn('academic_year_id', $years)->activeOn($on)
            ->with(['grants' => fn ($q) => $q->whereNull('revoked_at')])->get();
        foreach ($sponsorships as $s) {
            $primary = $s->type === SponsorType::Primary;
            $out[] = new ActiveAssignment($primary ? AssignmentType::ClassSponsor : AssignmentType::AssistantSponsor, $s->academic_year_id, $s->class_section_id,
                grants: $primary ? [] : $s->grants->map(fn ($g) => $g->report_type.'.'.$g->action)->values()->all());
        }

        return $out;
    }
}
