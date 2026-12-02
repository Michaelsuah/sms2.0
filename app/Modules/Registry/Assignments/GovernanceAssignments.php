<?php

declare(strict_types=1);

namespace App\Modules\Registry\Assignments;

use App\Modules\Authorization\Geo\GeoLevel;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Registry\Actions\CurrentDistrict;
use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryAuthority;
use App\Modules\Registry\Codes\RegistryRefused;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\GovernanceAssignment;
use App\Modules\Registry\Models\GovernanceAssignmentEvent;
use App\Modules\Registry\Models\GovernanceRole;
use App\Modules\Registry\Models\School;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Governance assignment records (§8.6.4, GOV-01, D-02, D-70): the only writer of governance_assignments.
 *
 *  - Each assignment has a governance user, a role and its target (school, district, county; none for Ministry),
 *    effective-from, optional effective-to, the assigning AfroLandTech user and a reason.
 *  - Acting scope always has an end date, and only the next-level officer can hold it (§8.6.4, §16.4).
 *  - Ministry-level roles need the written authorization reference (D-70; EV-06 keeps production Ministry accounts
 *    on demonstration data until the authorization exists — enforced fully in Prompt 34).
 *  - Reassignment ends the old assignment and starts a new one; nothing is edited or deleted; every event is kept in
 *    governance_assignment_history and the audit log.
 * Scope is read from these rows on every request (RegistryGeoAssignments), so a change takes effect immediately.
 */
final class GovernanceAssignments
{
    public function __construct(
        private readonly RegistryAuthority $authority,
        private readonly AuditLogger $audit,
        private readonly CurrentDistrict $districts,
    ) {}

    public function assign(
        RegistryActor $actor,
        CentralUser $user,
        GovernanceRole $role,
        ?string $targetId,
        CarbonImmutable $from,
        ?CarbonImmutable $to,
        bool $acting,
        string $reason,
        ?string $authorizationReference = null,
    ): GovernanceAssignment {
        $this->authority->require($actor, RegistryAuthority::ASSIGNMENTS);
        $reason = $this->cleanReason($reason);
        $authorizationReference = $authorizationReference === null || trim($authorizationReference) === '' ? null : mb_substr(trim($authorizationReference), 0, 255);
        [$from, $to] = [$from->startOfDay(), $to?->startOfDay()];

        if ($user->domain !== 'governance') {
            throw new RegistryRefused('Only governance accounts can hold a governance assignment; platform and school accounts cannot (§8.6.5, D-03).');
        }
        if ($user->isSuspended()) {
            throw new RegistryRefused('This governance account is suspended; reinstate it before assigning it.');
        }
        if ($acting && $to === null) {
            throw new RegistryRefused('Acting scope needs an end date (§8.6.4, §16.4).');
        }
        if ($to !== null && $to->lt($from)) {
            throw new RegistryRefused('An assignment cannot end before it starts.');
        }
        if ($role->needsAuthorizationReference() && ($authorizationReference === null || mb_strlen($authorizationReference) < 3)) {
            throw new RegistryRefused('A Ministry-level assignment needs the written authorization reference from the education authority (D-70), at least 3 characters.');
        }

        return DB::connection('central')->transaction(function () use ($actor, $user, $role, $targetId, $from, $to, $acting, $reason, $authorizationReference) {
            // Re-checked on the locked row: the account may have been suspended or changed since it was loaded.
            $locked = CentralUser::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->domain !== 'governance' || $locked->isSuspended()) {
                throw new RegistryRefused('This account is not an active governance account.');
            }
            $target = $this->target($role, $targetId);
            $columns = $this->targetColumns($role, $target);

            if ($acting) {
                $this->requireNextLevelOfficer($user, $role, $target, $from, $to);
            }
            $this->refuseOverlap($user, $role, $columns, $from, $to);

            $assignment = new GovernanceAssignment;
            $assignment->forceFill([
                'central_user_id' => $user->id, 'role' => $role, 'level' => $role->level(), ...$columns,
                'effective_from' => $from, 'effective_to' => $to, 'is_acting' => $acting, 'assigned_by' => $actor->id(),
                'reason' => $reason, 'authorization_reference' => $authorizationReference,
            ])->save();

            $this->history($assignment, 'assigned', $actor, $reason);
            $this->audit->record('governance.assignment_created', $assignment, after: $this->snapshot($assignment), reason: $reason, domain: AuditDomain::Platform, actor: $actor->audit());

            return $assignment;
        }, 3);
    }

    /**
     * Ends an assignment on $lastDay (inclusive). An assignment can only be shortened, never extended or reopened, and
     * one that has already ended cannot be ended again (security review S10-4). Acting assignments that depended on
     * this one (the officer's acting scope one level down, in this area) end on the same day (code review C10-1).
     */
    public function end(RegistryActor $actor, GovernanceAssignment $assignment, CarbonImmutable $lastDay, string $reason): GovernanceAssignment
    {
        $this->authority->require($actor, RegistryAuthority::ASSIGNMENTS);
        $reason = $this->cleanReason($reason);
        $lastDay = $lastDay->startOfDay();

        return DB::connection('central')->transaction(function () use ($actor, $assignment, $lastDay, $reason) {
            $row = $this->close($actor, $assignment->id, $lastDay, $reason, 'ended');
            $assignment->setRawAttributes($row->getAttributes(), true);

            return $row;
        }, 3);
    }

    /**
     * Reassignment (§8.6.4): ends $old the day before $from and starts the same role and target for $successor.
     * The old assignment's history gets a "reassigned" event naming the successor assignment (code review C10-6).
     * A Ministry successor needs their own authorization reference (D-70).
     */
    public function reassign(RegistryActor $actor, GovernanceAssignment $old, CentralUser $successor, CarbonImmutable $from, string $reason, ?string $authorizationReference = null): GovernanceAssignment
    {
        $this->authority->require($actor, RegistryAuthority::ASSIGNMENTS);
        $reason = $this->cleanReason($reason);

        return DB::connection('central')->transaction(function () use ($actor, $old, $successor, $from, $reason, $authorizationReference) {
            $ended = $this->close($actor, $old->id, $from->startOfDay()->subDay(), $reason, 'ended');
            $new = $this->assign($actor, $successor, $ended->role, $ended->school_id ?? $ended->district_id ?? $ended->county_id, $from, null, false, $reason, $authorizationReference);
            $this->history($ended, 'reassigned', $actor, $reason, ['successor_assignment' => $new->id]);
            $old->setRawAttributes($ended->fresh()?->getAttributes() ?? $ended->getAttributes(), true);

            return $new;
        }, 3);
    }

    /**
     * Ends the acting assignments of a school whose administrative district changes on $from (D-39): the DEO who
     * covered it as acting Principal is no longer the next-level officer. Called by RegistryService::reassign() inside
     * its transaction; the registry change itself is authorised there.
     *
     * @internal
     */
    public function endActingForRedistrictedSchool(RegistryActor $actor, School $school, CarbonImmutable $from, string $reason): void
    {
        $rows = GovernanceAssignment::query()->where('school_id', $school->id)->where('is_acting', true)->whereNull('ended_at')
            ->where('effective_to', '>=', $from->toDateString())->lockForUpdate()->get();

        foreach ($rows as $row) {
            $this->close($actor, $row->id, $from->subDay(), 'School moved to another district: '.$reason, 'ended', allowFutureStart: true);
        }
    }

    /** Ends one assignment and, recursively, the acting assignments that depended on it. */
    private function close(RegistryActor $actor, string $id, CarbonImmutable $lastDay, string $reason, string $event, bool $allowFutureStart = false): GovernanceAssignment
    {
        /** @var GovernanceAssignment $row */
        $row = GovernanceAssignment::query()->whereKey($id)->lockForUpdate()->firstOrFail();
        $today = CarbonImmutable::now('UTC')->startOfDay();

        if ($row->ended_at !== null || ($row->effective_to !== null && $row->effective_to->lt($today))) {
            throw new RegistryRefused('This assignment has already ended; its history cannot be changed.');
        }
        $dayBefore = $row->effective_from->subDay();
        if ($lastDay->lt($dayBefore)) {
            if (! $allowFutureStart) {
                throw new RegistryRefused('The last day cannot be more than one day before the assignment starts ('.$row->effective_from->toDateString().').');
            }
            $lastDay = $dayBefore;
        }
        if ($lastDay->equalTo($dayBefore)) {
            // Ending on the day before the start cancels an assignment that has not taken effect: it never grants scope.
            $reason .= ' (cancelled before it took effect)';
        }
        if ($row->effective_to !== null && $lastDay->gte($row->effective_to)) {
            throw new RegistryRefused('This assignment already ends on '.$row->effective_to->toDateString().'; it can only be ended earlier.');
        }

        $before = $this->snapshot($row);
        $row->forceFill(['effective_to' => $lastDay, 'ended_at' => CarbonImmutable::now('UTC'), 'ended_by' => $actor->id(), 'end_reason' => mb_substr($reason, 0, 500)])->save();

        $this->history($row, $event, $actor, $reason);
        $this->audit->record('governance.assignment_ended', $row, before: $before, after: $this->snapshot($row), reason: $reason, domain: AuditDomain::Platform, actor: $actor->audit());

        foreach ($this->dependentActing($row, $lastDay) as $dependent) {
            $this->close($actor, $dependent->id, $lastDay, 'The covering '.$row->role->label().' assignment ended: '.$reason, 'ended', allowFutureStart: true);
        }

        return $row;
    }

    /**
     * Acting assignments of the same officer, one level down, inside the area of $covering, still running after $lastDay.
     *
     * @return Collection<int, GovernanceAssignment>
     */
    private function dependentActing(GovernanceAssignment $covering, CarbonImmutable $lastDay): Collection
    {
        if ($covering->is_acting) {
            return collect();
        }

        $lower = collect(GovernanceRole::cases())->first(fn (GovernanceRole $r) => $r->actingCoveredBy() === $covering->role);
        if ($lower === null) {
            return collect();
        }

        $query = GovernanceAssignment::query()->where('central_user_id', $covering->central_user_id)->where('role', $lower->value)
            ->where('is_acting', true)->whereNull('ended_at')->where('effective_to', '>', $lastDay->toDateString())
            ->where('effective_to', '>=', CarbonImmutable::now('UTC')->toDateString());

        $query = match ($covering->role) {
            GovernanceRole::Deo => $query->whereIn('school_id', CurrentDistrict::asOf($lastDay)->where('sda.district_id', $covering->district_id)->select('sda.school_id')),
            GovernanceRole::CountyOfficer => $query->whereIn('district_id', District::query()->where('county_id', $covering->county_id)->select('id')),
            default => $query,
        };

        return $query->lockForUpdate()->get();
    }

    private function target(GovernanceRole $role, ?string $targetId): School|District|County|null
    {
        if ($role->level() === GeoLevel::National) {
            return null;
        }

        $model = match ($role->level()) {
            GeoLevel::School => School::query(),
            GeoLevel::District => District::query(),
            default => County::query(),
        };
        $target = $targetId === null || $targetId === '' ? null : $model->whereKey($targetId)->first();

        if ($target === null) {
            throw new RegistryRefused('Choose the '.$role->level()->value.' this '.$role->label().' is assigned to.');
        }
        if (! $target->isActive()) {
            throw new RegistryRefused($target->label().' is inactive, so no new assignment can be made to it.');
        }

        return $target;
    }

    /** @return array{school_id: ?string, district_id: ?string, county_id: ?string} */
    private function targetColumns(GovernanceRole $role, School|District|County|null $target): array
    {
        return [
            'school_id' => $target instanceof School ? $target->id : null,
            'district_id' => $target instanceof District ? $target->id : null,
            'county_id' => $target instanceof County ? $target->id : null,
        ];
    }

    /**
     * §8.6.4: "the next-level officer can be granted temporary acting scope". The officer must hold the covering
     * (non-acting) assignment for the WHOLE acting period, and an acting Principal's school must stay in that officer's
     * district for the whole period (code review C10-1, security review S10-1). If the covering assignment ends early,
     * close() ends the acting one too; if the school moves district, RegistryService::reassign() does.
     */
    private function requireNextLevelOfficer(CentralUser $user, GovernanceRole $role, School|District|County|null $target, CarbonImmutable $from, ?CarbonImmutable $to): void
    {
        $to ?? throw new RegistryRefused('Acting scope needs an end date (§8.6.4, §16.4).');
        $over = $role->actingCoveredBy() ?? throw new RegistryRefused('There is no acting scope at Ministry level.');

        $query = GovernanceAssignment::query()->where('central_user_id', $user->id)->where('role', $over->value)->where('is_acting', false)
            ->where('effective_from', '<=', $from->toDateString())
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $to->toDateString()));

        if ($target instanceof School) {
            $assignment = $this->districts->assignmentOn($target, $from);
            if ($assignment === null || ($assignment->effective_to !== null && $assignment->effective_to->lt($to))) {
                throw new RegistryRefused('The school changes district during the acting period; give acting scope only up to the day before the change.');
            }
            $query->where('district_id', $assignment->district_id);
        } elseif ($target instanceof District) {
            $query->where('county_id', $target->county_id);
        }

        if ($query->doesntExist()) {
            throw new RegistryRefused('Acting scope can only be given to the next-level officer: the '.$over->label().' responsible for '.($target?->label() ?? 'this area').' from '.$from->toDateString().' to '.$to->toDateString().' (§8.6.4).');
        }
    }

    /** @param array{school_id: ?string, district_id: ?string, county_id: ?string} $columns */
    private function refuseOverlap(CentralUser $user, GovernanceRole $role, array $columns, CarbonImmutable $from, ?CarbonImmutable $to): void
    {
        $query = GovernanceAssignment::query()->where('central_user_id', $user->id)->where('role', $role->value)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $from->toDateString()))
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereColumn('effective_to', '>=', 'effective_from'));
        if ($to !== null) {
            $query->where('effective_from', '<=', $to->toDateString());
        }
        foreach ($columns as $column => $value) {
            $value === null ? $query->whereNull($column) : $query->where($column, $value);
        }

        if ($query->exists()) {
            throw new RegistryRefused('This person already holds this assignment for an overlapping period. End it first or choose other dates.');
        }
    }

    /** @param array<string, string> $extra */
    private function history(GovernanceAssignment $assignment, string $event, RegistryActor $actor, string $reason, array $extra = []): void
    {
        (new GovernanceAssignmentEvent)->forceFill([
            'governance_assignment_id' => $assignment->id, 'event' => $event, 'snapshot' => [...$this->snapshot($assignment), ...$extra],
            'actor_id' => $actor->id(), 'reason' => $reason, 'occurred_at' => CarbonImmutable::now('UTC'),
        ])->save();
    }

    /** @return array<string, mixed> */
    private function snapshot(GovernanceAssignment $a): array
    {
        return [
            'user' => $a->central_user_id, 'role' => $a->role->value, 'level' => $a->level->value,
            'school' => $a->school_id === null ? null : School::query()->whereKey($a->school_id)->value('code'),
            'district' => $a->district_id === null ? null : District::query()->whereKey($a->district_id)->value('code'),
            'county' => $a->county_id === null ? null : County::query()->whereKey($a->county_id)->value('code'),
            'from' => $a->effective_from->toDateString(), 'to' => $a->effective_to?->toDateString(), 'acting' => $a->is_acting,
            'authorization_reference' => $a->authorization_reference,
        ];
    }

    private function cleanReason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new RegistryRefused('Give a reason (3 to 500 characters); it is kept in the history.');
        }

        return $reason;
    }
}
