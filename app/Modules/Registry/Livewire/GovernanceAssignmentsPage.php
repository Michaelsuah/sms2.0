<?php

declare(strict_types=1);

namespace App\Modules\Registry\Livewire;

use App\Modules\Authorization\Geo\GeoLevel;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Registry\Actions\RegistryAuthority;
use App\Modules\Registry\Assignments\GovernanceAssignments;
use App\Modules\Registry\Assignments\VacancyDetector;
use App\Modules\Registry\Codes\RegistryRefused;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\GovernanceAssignment;
use App\Modules\Registry\Models\GovernanceRole;
use App\Modules\Registry\Models\School;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/**
 * Governance assignments (§8.6.4, GOV-01): who is Principal, DEO, County Education Officer or Ministry-level, for what,
 * from when to when; acting scope with its mandatory end date; ending an assignment; and the vacancy flags.
 * Permission governance.users_manage (platform), feature governance.assignments.
 */
#[Title('Governance assignments')]
final class GovernanceAssignmentsPage extends RegistryScreen
{
    public string $filterRole = '';

    public string $show = 'current';

    public string $email = '';

    public string $role = 'deo';

    public string $target = '';

    public string $from = '';

    public string $to = '';

    public bool $acting = false;

    public string $reason = '';

    public string $authorizationReference = '';

    /** @var array<string, string> */
    public array $endDay = [];

    /** @var array<string, string> */
    public array $endReason = [];

    protected function permission(): string
    {
        return RegistryAuthority::ASSIGNMENTS;
    }

    public function assign(GovernanceAssignments $service): void
    {
        $done = $this->attempt(function () use ($service) {
            $user = CentralUser::query()->where('domain', 'governance')->where('email', mb_strtolower(trim($this->email)))->first()
                ?? throw new RegistryRefused('No governance account has this email address. Create the account first.');
            $role = GovernanceRole::tryFrom($this->role) ?? throw new RegistryRefused('Choose a role.');

            return $service->assign($this->actor(), $user, $role, $this->targetId($role), $this->day($this->from),
                trim($this->to) === '' ? null : $this->day($this->to), $this->acting, $this->reason, $this->authorizationReference);
        }, 'Assignment recorded. The scope applies from its start date.', 'assign');

        if ($done) {
            $this->reset('email', 'target', 'from', 'to', 'acting', 'reason', 'authorizationReference');
        }
    }

    public function end(string $id, GovernanceAssignments $service): void
    {
        $assignment = GovernanceAssignment::query()->findOrFail($id);
        $this->attempt(fn () => $service->end($this->actor(), $assignment, $this->day($this->endDay[$id] ?? ''), $this->endReason[$id] ?? ''),
            'Assignment ended. The history is kept.', 'end.'.$id);
    }

    private function targetId(GovernanceRole $role): ?string
    {
        $code = trim($this->target);

        return match ($role->level()) {
            GeoLevel::School => School::query()->where('code', $code)->value('id'),
            GeoLevel::District => District::query()->where('code', $code)->value('id'),
            GeoLevel::County => County::query()->where('code', $code)->value('id'),
            GeoLevel::National => null,
        };
    }

    public function render(VacancyDetector $vacancies): View
    {
        $today = CarbonImmutable::now('UTC')->toDateString();
        $assignments = GovernanceAssignment::query()->with(['user:id,name,email', 'school:id,code,name', 'district:id,code,name', 'county:id,code,name'])
            ->when(GovernanceRole::tryFrom($this->filterRole) !== null, fn ($q) => $q->where('role', $this->filterRole))
            ->when($this->show === 'current', fn ($q) => $q->where('effective_from', '<=', $today)->where(fn ($w) => $w->whereNull('effective_to')->orWhere('effective_to', '>=', $today)))
            ->when($this->show === 'future', fn ($q) => $q->where('effective_from', '>', $today))
            ->when($this->show === 'ended', fn ($q) => $q->whereNotNull('effective_to')->where('effective_to', '<', $today))
            ->orderBy('role')->orderByDesc('effective_from')->limit(300)->get();

        return view('registry::livewire.assignments', [
            'assignments' => $assignments,
            'vacancies' => $vacancies->vacancies(),
            'roles' => collect(GovernanceRole::cases())->mapWithKeys(fn (GovernanceRole $r) => [$r->value => $r->label()])->all(),
            'selectedRole' => GovernanceRole::tryFrom($this->role),
        ]);
    }
}
