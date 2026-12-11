<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Recipients;

use App\Modules\Authorization\Access\PermissionHolders;
use App\Modules\Students\Support\LiberianPhone;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Resolves recipients inside the RESOLVED school (§12.2, §12.3 "class SMS (all guardians of a class)", "grade SMS",
 * "parent/teacher/staff/school-wide SMS"; §21 Grade Change Alerts "… Parent/Guardian Management (recipients)").
 * Read-only queries on the school's own database: user accounts, guardians of currently enrolled learners (an open
 * enrolment), staff records. Groups never cross schools.
 *
 * Groups: class (section) and level (class_level) → guardians of learners with an open enrolment there; parents →
 * guardians of every learner with an open enrolment; staff → active staff records; teachers → active staff linked to
 * an account holding the teaching permission (ADR 0022 §3); school → parents and staff; holders → staff accounts with
 * the given permissions or roles (administrators, for notices).
 */
final class SchoolDirectory
{
    public function __construct(private readonly PermissionHolders $holders) {}

    /**
     * @param  list<RecipientSpec>  $specs
     * @return list<ResolvedRecipient>
     */
    public function resolve(array $specs): array
    {
        $out = [];
        foreach ($specs as $spec) {
            foreach ($this->one($spec) as $recipient) {
                $out[$recipient->kind.':'.($recipient->id ?? $recipient->phone)] = $recipient;
            }
        }

        return array_values($out);
    }

    /** @return list<ResolvedRecipient> */
    private function one(RecipientSpec $spec): array
    {
        return match ($spec->kind) {
            'user' => $this->users([(string) $spec->id]),
            'guardian' => $this->guardians(fn ($q) => $q->where('g.id', $spec->id)),
            'staff' => $this->staff(fn ($q) => $q->where('s.id', $spec->id)),
            'phone' => $this->phone($spec),
            'group:class' => $this->guardians(fn ($q) => $q->whereIn('g.id', $this->enrolledGuardians()->where('e.class_section_id', (string) ($spec->params['section'] ?? '')))),
            'group:level' => $this->guardians(fn ($q) => $q->whereIn('g.id', $this->enrolledGuardians()
                ->join('class_sections as cs', 'cs.id', '=', 'e.class_section_id')->where('cs.class_level_id', (string) ($spec->params['class_level'] ?? '')))),
            'group:parents' => $this->guardians(fn ($q) => $q->whereIn('g.id', $this->enrolledGuardians())),
            'group:staff' => $this->staff(fn ($q) => $q),
            'group:teachers' => $this->staff(fn ($q) => $q->whereIn('s.user_id', $this->holders->inSchool(['grades.enter']))),
            'group:school' => [...$this->guardians(fn ($q) => $q->whereIn('g.id', $this->enrolledGuardians())), ...$this->staff(fn ($q) => $q)],
            'group:holders' => $this->users($this->holders->inSchool((array) ($spec->params['permissions'] ?? []), (array) ($spec->params['roles'] ?? []))),
            default => throw new InvalidArgumentException('This recipient cannot be resolved inside a school.'),
        };
    }

    /**
     * Is this guardian linked to a learner with an open enrolment in one of these classes (sections)? Used to keep
     * an individual guardian message within the sender's class scope (security review H2, §16.2).
     *
     * @param  list<string>  $sectionIds
     */
    public function guardianInSections(string $guardianId, array $sectionIds): bool
    {
        return $sectionIds !== [] && $this->enrolledGuardians()->whereIn('e.class_section_id', $sectionIds)->where('sg.guardian_id', $guardianId)->exists();
    }

    /** @param list<string> $ids @return list<ResolvedRecipient> */
    private function users(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::connection('tenant')->table('users')->whereIn('id', $ids)->where('status', 'active')->orderBy('name')
            ->get(['id', 'name', 'phone', 'email'])
            ->map(fn ($u) => new ResolvedRecipient('user', (string) $u->id, (string) $u->name, LiberianPhone::normalize($u->phone), $u->email ?: null, (string) $u->id))
            ->all();
    }

    /** @return list<ResolvedRecipient> */
    private function guardians(\Closure $filter): array
    {
        $query = DB::connection('tenant')->table('guardians as g')->orderBy('g.last_name')->orderBy('g.first_name');
        $filter($query);

        return $query->get(['g.id', 'g.first_name', 'g.last_name', 'g.phone', 'g.email'])
            ->map(fn ($g) => new ResolvedRecipient('guardian', (string) $g->id, trim($g->first_name.' '.$g->last_name), LiberianPhone::normalize($g->phone), $g->email ?: null))
            ->all();
    }

    /** @return list<ResolvedRecipient> */
    private function staff(\Closure $filter): array
    {
        $query = DB::connection('tenant')->table('staff as s')->where('s.status', 'active')->orderBy('s.last_name')->orderBy('s.first_name');
        $filter($query);

        return $query->get(['s.id', 's.first_name', 's.last_name', 's.phone', 's.email', 's.user_id'])
            ->map(fn ($s) => new ResolvedRecipient('staff', (string) $s->id, trim($s->first_name.' '.$s->last_name), LiberianPhone::normalize($s->phone), $s->email ?: null, $s->user_id ?: null))
            ->all();
    }

    /** Guardian ids of learners with an open enrolment, as a sub-query (alias e = enrollments). */
    private function enrolledGuardians(): Builder
    {
        return DB::connection('tenant')->table('student_guardians as sg')->join('enrollments as e', 'e.student_id', '=', 'sg.student_id')
            ->where('e.status', 'enrolled')->whereNull('e.effective_to')->select('sg.guardian_id');
    }

    /** @return list<ResolvedRecipient> */
    private function phone(RecipientSpec $spec): array
    {
        $number = LiberianPhone::normalize((string) ($spec->params['number'] ?? ''));
        if ($number === null) {
            return [];
        }
        $label = (string) ($spec->params['label'] ?? '');

        return [new ResolvedRecipient('phone', null, $label !== '' ? $label : substr($number, 0, 4).' •••• '.substr($number, -4), $number)];
    }
}
