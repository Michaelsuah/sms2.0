<?php

declare(strict_types=1);

namespace App\Modules\ClassSponsors\Actions;

use App\Modules\Authorization\Scope\ReportType;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Support\OpenYear;
use App\Modules\Classes\Support\Reason;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\ClassSponsors\Models\AssistantSponsorGrant;
use App\Modules\ClassSponsors\Models\ClassSponsorAssignment;
use App\Modules\ClassSponsors\Models\SponsorType;
use App\Modules\Dashboard\Setup\SetupChecklist;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\SchoolConfig\Settings\SchoolSettings;
use App\Modules\Staff\Api\TeachingStaff;
use App\Modules\Staff\Models\StaffMember;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Class Sponsor and Assistant Sponsor assignment (§10.3.1; CLS-02; AUZ-03). sponsors.assign only ("made by an
 * authorized school administrator"), scoped to Academic Year → Class, every change audited with a reason.
 *
 *  - The person is a staff member who already holds a teaching role (TeachingStaff).
 *  - Exactly one ACTIVE primary per class: the section row is locked FOR UPDATE while checking, and the database
 *    refuses a second open primary (one_open_primary_sponsor_per_class) even if two requests race.
 *  - One primary sponsorship per teacher per year unless the school allows more (D17-3).
 *  - A mid-year change ends the current primary the day before and starts the new one, in one transaction.
 *  - An Assistant Sponsor starts with NO grants; each report type × action is granted individually.
 *  - Sponsorship never grants grade entry or editing: that is the class-subject assignment only (ScopeEvaluator).
 */
final class Sponsors
{
    public function __construct(
        private readonly Authority $authority,
        private readonly AuditLogger $audit,
        private readonly TeachingStaff $teaching,
        private readonly SchoolSettings $settings,
    ) {}

    public function assign(?Identity $actor, ClassSection $section, StaffMember $staff, SponsorType $type, string|CarbonImmutable $from, string $reason): ClassSponsorAssignment
    {
        $this->authority->require($actor, Authority::SPONSORS);
        $reason = Reason::require($reason);
        $from = Reason::date($from, 'effective_from');
        OpenYear::requireWithin($section->academic_year_id, $from, 'effective_from');
        $this->requireTeacher($staff);

        return $this->guarded(fn () => DB::connection('tenant')->transaction(function () use ($actor, $section, $staff, $type, $from, $reason) {
            // Lock order: the staff row, then the class section. The staff lock makes D17-3 (one primary sponsorship
            // per teacher and year) safe when two classes are given the same teacher at once (C17-7).
            StaffMember::query()->whereKey($staff->id)->lockForUpdate()->first();
            ClassSection::query()->whereKey($section->id)->lockForUpdate()->first();
            $this->checkFree($section, $staff, $type, $from);

            return $this->start($actor, $section, $staff, $type, $from, $reason);
        }));
    }

    /** Mid-year change of the primary sponsor (§10.3.1): end the current one the day before, start the new one. */
    public function changePrimary(?Identity $actor, ClassSection $section, StaffMember $staff, string|CarbonImmutable $from, string $reason): ClassSponsorAssignment
    {
        $this->authority->require($actor, Authority::SPONSORS);
        $reason = Reason::require($reason);
        $from = Reason::date($from, 'effective_from');
        OpenYear::requireWithin($section->academic_year_id, $from, 'effective_from');
        $this->requireTeacher($staff);

        return $this->guarded(fn () => DB::connection('tenant')->transaction(function () use ($actor, $section, $staff, $from, $reason) {
            StaffMember::query()->whereKey($staff->id)->lockForUpdate()->first();
            ClassSection::query()->whereKey($section->id)->lockForUpdate()->first();
            $current = ClassSponsorAssignment::query()->where('class_section_id', $section->id)->where('type', SponsorType::Primary->value)
                ->whereNull('effective_to')->lockForUpdate()->first();
            if ($current === null) {
                throw new RecordRefused("{$section->name} has no Class Sponsor to replace. Assign one instead.");
            }
            if ($current->staff_id === $staff->id) {
                throw RecordRefused::fields(['staff_id' => 'This person is already the Class Sponsor.']);
            }
            if ($from->lte($current->effective_from)) {
                throw RecordRefused::fields(['effective_from' => 'The new sponsor must start after '.$current->effective_from->toDateString().'.']);
            }
            $this->close($actor, $current, $from->subDay(), $reason);
            $this->checkFree($section, $staff, SponsorType::Primary, $from);

            return $this->start($actor, $section, $staff, SponsorType::Primary, $from, $reason);
        }));
    }

    public function end(?Identity $actor, ClassSponsorAssignment $assignment, string|CarbonImmutable $to, string $reason): void
    {
        $this->authority->require($actor, Authority::SPONSORS);
        $reason = Reason::require($reason);
        $to = Reason::date($to, 'effective_to');
        OpenYear::requireWithin($assignment->section->academic_year_id, $to, 'effective_to');
        DB::connection('tenant')->transaction(function () use ($actor, $assignment, $to, $reason) {
            $locked = ClassSponsorAssignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            if ($locked->effective_to !== null) {
                throw new RecordRefused('This assignment has already ended.');
            }
            if ($to->lt($locked->effective_from)) {
                throw RecordRefused::fields(['effective_to' => 'An assignment cannot end before it starts.']);
            }
            $this->close($actor, $locked, $to, $reason);
        });
    }

    public function grant(?Identity $actor, ClassSponsorAssignment $assignment, ReportType $report, string $action, string $reason): AssistantSponsorGrant
    {
        $this->authority->require($actor, Authority::SPONSORS);
        $reason = Reason::require($reason);
        $report->permission($action);
        OpenYear::require($assignment->section->academic_year_id);

        return DB::connection('tenant')->transaction(function () use ($actor, $assignment, $report, $action, $reason) {
            // Checked on the locked row: an end committed at the same moment must not receive a grant (C17-8, S17-9).
            $locked = ClassSponsorAssignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            if ($locked->type !== SponsorType::Assistant || $locked->effective_to !== null) {
                throw new RecordRefused('Report permissions are granted only to an active Assistant Sponsor.');
            }
            $existing = $assignment->grants()->whereNull('revoked_at')->where('report_type', $report->value)->where('action', $action)->first();
            if ($existing !== null) {
                return $existing;
            }
            $grant = new AssistantSponsorGrant;
            $grant->forceFill(['class_sponsor_assignment_id' => $assignment->id, 'report_type' => $report->value, 'action' => $action,
                'granted_by' => $actor->identityId(), 'granted_at' => CarbonImmutable::now('UTC'), 'reason' => $reason])->save();
            $this->audit->record('sponsors.assistant_grant_added', $assignment, after: ['report_type' => $report->value, 'action' => $action,
                'class' => $assignment->class_section_id, 'year' => $assignment->academic_year_id], reason: $reason, domain: AuditDomain::School);

            return $grant;
        });
    }

    public function revoke(?Identity $actor, ClassSponsorAssignment $assignment, ReportType $report, string $action, string $reason): void
    {
        $this->authority->require($actor, Authority::SPONSORS);
        $reason = Reason::require($reason);
        $report->permission($action);
        OpenYear::require($assignment->section->academic_year_id);
        $revoked = $assignment->grants()->whereNull('revoked_at')->where('report_type', $report->value)->where('action', $action)
            ->update(['revoked_at' => CarbonImmutable::now('UTC'), 'revoked_by' => $actor->identityId(), 'revoke_reason' => $reason]);
        if ($revoked > 0) {
            ScopeEvaluator::forgetResolved();
            $this->audit->record('sponsors.assistant_grant_revoked', $assignment, before: ['report_type' => $report->value, 'action' => $action],
                reason: $reason, domain: AuditDomain::School);
        }
    }

    /**
     * Class sections of the year without an ACTIVE primary sponsor today (§10.3.1: flagged on the administrator
     * dashboard; class-wide reporting then rests with administrators and authorized assistants).
     *
     * @return Collection<int, ClassSection>
     */
    public static function unsponsored(string $yearId, ?CarbonImmutable $on = null): Collection
    {
        $on ??= CarbonImmutable::now('UTC');

        return ClassSection::query()->where('academic_year_id', $yearId)
            ->whereNotExists(fn ($q) => $q->from('class_sponsor_assignments')->whereColumn('class_sponsor_assignments.class_section_id', 'class_sections.id')
                ->where('type', SponsorType::Primary->value)->where('effective_from', '<=', $on->toDateString())
                ->where(fn ($w) => $w->whereNull('effective_to')->orWhere('effective_to', '>=', $on->toDateString())))
            ->orderBy('name')->get();
    }

    private function checkFree(ClassSection $section, StaffMember $staff, SponsorType $type, CarbonImmutable $from): void
    {
        $running = fn () => ClassSponsorAssignment::query()->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $from->toDateString()));
        if ($type === SponsorType::Primary) {
            if ($running()->where('class_section_id', $section->id)->where('type', SponsorType::Primary->value)->exists()) {
                throw new RecordRefused("{$section->name} already has an active Class Sponsor. Use \"Change sponsor\" for a mid-year change.");
            }
            if (! $this->settings->allowsMultipleSponsorships()
                && $running()->where('staff_id', $staff->id)->where('academic_year_id', $section->academic_year_id)->where('type', SponsorType::Primary->value)->exists()) {
                throw RecordRefused::fields(['staff_id' => 'This teacher already sponsors a class this year. Your school allows one class per sponsor (change it in Class settings).']);
            }
        }
        if ($running()->where('class_section_id', $section->id)->where('staff_id', $staff->id)->exists()) {
            throw RecordRefused::fields(['staff_id' => 'This person is already a sponsor or assistant of this class.']);
        }
    }

    private function start(Identity $actor, ClassSection $section, StaffMember $staff, SponsorType $type, CarbonImmutable $from, string $reason): ClassSponsorAssignment
    {
        $assignment = new ClassSponsorAssignment;
        $assignment->forceFill(['academic_year_id' => $section->academic_year_id, 'class_section_id' => $section->id, 'staff_id' => $staff->id,
            'type' => $type, 'effective_from' => $from->toDateString(), 'assigned_by' => $actor->identityId(), 'reason' => $reason])->save();
        $this->audit->record('sponsors.assigned', $assignment, after: ['type' => $type->value, 'class' => $section->name, 'staff' => $staff->employee_number,
            'user' => $staff->user_id, 'year' => $section->academic_year_id, 'from' => $from->toDateString()], reason: $reason, domain: AuditDomain::School);
        if ($type === SponsorType::Primary) {
            // Setup step "Staff" (§30.3): staff are recorded and a Class Sponsor is chosen.
            app(SetupChecklist::class)->complete('staff', $actor);
        }

        return $assignment;
    }

    private function close(Identity $actor, ClassSponsorAssignment $assignment, CarbonImmutable $to, string $reason): void
    {
        $assignment->forceFill(['effective_to' => $to->toDateString(), 'ended_by' => $actor->identityId(), 'end_reason' => $reason])->save();
        $this->audit->record('sponsors.ended', $assignment, after: ['type' => $assignment->type->value, 'to' => $to->toDateString()], reason: $reason, domain: AuditDomain::School);
    }

    private function requireTeacher(StaffMember $staff): void
    {
        if (! $this->teaching->isTeaching($staff)) {
            throw RecordRefused::fields(['staff_id' => 'A sponsor must be an active teacher: a staff record linked to a sign-in account with a teaching role.']);
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function guarded(callable $work): mixed
    {
        try {
            return $work();
        } catch (UniqueConstraintViolationException) {
            // Another administrator saved a sponsor for the same class at the same moment.
            throw new RecordRefused('This class already has an active Class Sponsor. Reload the page to see it.');
        }
    }
}
