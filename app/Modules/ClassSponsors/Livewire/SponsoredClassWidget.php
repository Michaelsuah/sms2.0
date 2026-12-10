<?php

declare(strict_types=1);

namespace App\Modules\ClassSponsors\Livewire;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\Authorization\Scope\AssignmentType;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * "My sponsored class" on the Class Sponsor dashboard (§10.3.1, §30.2; Prompt 09 placeholder owned by Prompt 17): the
 * classes the user sponsors (primary or assistant) today, with the number of learners. Attendance at a glance comes
 * with attendance (Prompt 19). students.view, class_sponsors feature, active sponsor assignment.
 */
#[Lazy]
final class SponsoredClassWidget extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    protected function featureKey(): string
    {
        return 'class_sponsors';
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('school')->user();

        return $user instanceof SchoolUser && $user->schoolTenantId() !== null && $user->schoolTenantId() === app(TenantContext::class)->tenantId()
            && app(Permissions::class)->has($user, 'students.view');
    }

    public function placeholder(): View
    {
        return view('dashboard::widgets.loading', ['title' => 'My sponsored class']);
    }

    public function render(): View
    {
        /** @var SchoolUser $user */
        $user = auth('school')->user();
        $mine = collect(app(ScopeEvaluator::class)->activeAssignments($user))
            ->filter(fn ($a) => in_array($a->type, [AssignmentType::ClassSponsor, AssignmentType::AssistantSponsor], true));
        $sections = ClassSection::query()->whereIn('id', $mine->pluck('classRef')->all())->with('level')->orderBy('name')->get();
        $today = CarbonImmutable::now('UTC')->toDateString();
        $counts = DB::connection('tenant')->table('enrollments')->whereIn('class_section_id', $sections->modelKeys())
            ->where('effective_from', '<=', $today)->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today))
            ->selectRaw('class_section_id, COUNT(*) AS n')->groupBy('class_section_id')->pluck('n', 'class_section_id');

        return view('school-records::widgets.sponsored-class', [
            'classes' => $sections->map(function (ClassSection $s) use ($mine, $counts) {
                $primary = $mine->contains(fn ($a) => $a->classRef === $s->id && $a->type === AssignmentType::ClassSponsor);
                // An Assistant Sponsor sees exactly what the administrator granted (§10.3.1; Prompt 17 §13 check).
                $grants = $primary ? [] : $mine->filter(fn ($a) => $a->classRef === $s->id)->flatMap(fn ($a) => $a->grants)->unique()->sort()->values()
                    ->map(fn (string $g) => ucfirst(str_replace('.', ' report: ', $g)))->all();

                return ['name' => $s->name, 'level' => $s->level->name, 'learners' => (int) ($counts[$s->id] ?? 0), 'primary' => $primary, 'grants' => $grants];
            }),
        ]);
    }
}
