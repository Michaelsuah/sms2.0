<?php

declare(strict_types=1);

namespace App\Modules\Timetable\Livewire;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Api\YearRef;
use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Staff\Api\TeachingStaff;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\Timetable\Models\TimetableEntry;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * "My classes today" on the Teacher dashboard (§30.2; Prompt 09 placeholder owned by Prompt 17): the teacher's own
 * lessons today from the timetable. timetable.view, the timetable feature, and only the teacher's own staff record.
 */
#[Lazy]
final class MyLessonsTodayWidget extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    protected function featureKey(): string
    {
        return 'timetable';
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('school')->user();

        return $user instanceof SchoolUser && $user->schoolTenantId() !== null && $user->schoolTenantId() === app(TenantContext::class)->tenantId()
            && app(Permissions::class)->has($user, 'timetable.view');
    }

    public function placeholder(): View
    {
        return view('dashboard::widgets.loading', ['title' => 'My classes today']);
    }

    public function render(): View
    {
        /** @var SchoolUser $user */
        $user = auth('school')->user();
        $staff = TeachingStaff::forUser($user);
        $today = CarbonImmutable::now('UTC');
        // Years whose dates include today, through the AcademicCalendar API (§9.11.6).
        $yearIds = array_map(fn (YearRef $y) => $y->id, array_filter(app(AcademicCalendar::class)->years(), fn (YearRef $y) => $y->covers($today)));
        $lessons = $staff === null || $yearIds === [] ? collect() : TimetableEntry::query()->where('staff_id', $staff->id)
            ->whereHas('slot', fn ($q) => $q->where('day_of_week', $today->dayOfWeekIso)->whereIn('academic_year_id', $yearIds))
            ->with(['slot', 'section', 'subject', 'room'])->get()->sortBy(fn ($e) => $e->slot->starts_at)->values();

        return view('school-records::widgets.my-lessons', ['lessons' => $lessons]);
    }
}
