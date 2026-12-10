<?php

declare(strict_types=1);

namespace App\Modules\Enrollment\Livewire;

use App\Modules\Classes\Livewire\RecordsPage;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\Enrollment\Actions\Enrollments;
use App\Modules\Enrollment\Models\Enrollment;
use App\Modules\Enrollment\Models\EnrollmentStatus;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentStatus;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Enrolment: placing learners in a class for an academic year (§10.2, §10.2.3; STU-05; P16-F1). enrollment.manage.
 * Age is never asked and never checked. A full class needs a reason (D17-2); a returning learner a placement reason.
 */
#[Layout('platform-admin::layout')]
#[Title('Enrolment')]
final class EnrollmentPage extends Component
{
    use RecordsPage {
        authorizeComponent as private recordsPageAllows;
    }

    public string $year = '';

    public string $section = '';

    public string $search = '';

    public string $student_id = '';

    public string $effective_from = '';

    public string $placement_reason = '';

    public string $over_capacity_reason = '';

    /** Move or end one enrolment: "move:<id>" or "end:<id>". */
    public string $mode = '';

    public string $to_section = '';

    public string $end_status = '';

    public string $reason = '';

    /**
     * The page lists and searches every learner of the school, so it needs school-wide student scope as well as
     * enrollment.manage (security review S17-6; D17-1): a custom role holding only enrollment.manage sees nothing.
     */
    protected function authorizeComponent(): bool
    {
        return $this->recordsPageAllows() && app(StudentAuthority::class)->seesAll(auth('school')->user());
    }

    protected function pagePermission(): string
    {
        return Authority::ENROLLMENT;
    }

    public function mount(): void
    {
        $this->year = $this->defaultYearId();
        $this->effective_from = now('UTC')->toDateString();
    }

    public function updatedYear(): void
    {
        $this->reset(['section', 'student_id', 'mode']);
    }

    public function choose(string $studentId): void
    {
        $this->requireWritable();
        $this->student_id = Student::query()->findOrFail($studentId)->id;
    }

    public function enroll(Enrollments $enrollments): void
    {
        $ok = $this->attempt(fn () => $enrollments->enroll($this->user(), Student::query()->findOrFail($this->student_id), ClassSection::query()->findOrFail($this->section),
            $this->effective_from, $this->placement_reason, $this->over_capacity_reason), 'The learner is enrolled.');
        if ($ok) {
            $this->reset(['student_id', 'placement_reason', 'over_capacity_reason', 'search']);
        }
    }

    public function open(string $mode): void
    {
        $this->requireWritable();
        $this->resetErrorBag();
        [$this->mode, $this->to_section, $this->end_status, $this->reason, $this->over_capacity_reason] = [$mode, '', '', '', ''];
    }

    public function submit(Enrollments $enrollments): void
    {
        [$action, $id] = explode(':', $this->mode.':') + [1 => ''];
        $ok = $this->attempt(function () use ($enrollments, $action, $id) {
            $enrollment = Enrollment::query()->findOrFail($id);
            if ($action === 'move') {
                $enrollments->move($this->user(), $enrollment, ClassSection::query()->findOrFail($this->to_section), $this->effective_from, $this->reason, $this->over_capacity_reason);
            } elseif ($action === 'end') {
                $enrollments->end($this->user(), $enrollment, EnrollmentStatus::tryFrom($this->end_status) ?? EnrollmentStatus::Enrolled, $this->effective_from, $this->reason);
            }
        }, 'Saved.');
        if ($ok) {
            $this->reset(['mode', 'to_section', 'end_status', 'reason', 'over_capacity_reason']);
        }
    }

    public function render(): View
    {
        $sections = $this->year === '' ? collect() : ClassSection::query()->where('academic_year_id', $this->year)->orderBy('name')->get();
        $section = $this->section === '' ? null : ClassSection::query()->with('level')->find($this->section);
        $enrolled = $section === null ? collect() : Enrollment::query()->where('class_section_id', $section->id)->whereNull('effective_to')
            ->with('student')->get()->sortBy(fn ($e) => $e->student->last_name.' '.$e->student->first_name)->values();
        $term = trim($this->search);
        $candidates = $section === null || mb_strlen($term) < 2 ? collect() : Student::query()
            ->whereNotIn('status', array_map(fn (StudentStatus $s) => $s->value, array_filter(StudentStatus::cases(), fn (StudentStatus $s) => $s->hasLeft())))
            ->whereNotExists(fn ($q) => $q->from('enrollments')->whereColumn('enrollments.student_id', 'students.id')
                ->where('enrollments.academic_year_id', $this->year)->whereNull('enrollments.effective_to'))
            ->where(fn ($w) => $w->where('last_name', 'like', "%{$term}%")->orWhere('first_name', 'like', "%{$term}%")->orWhere('student_id', 'like', "%{$term}%"))
            ->orderBy('last_name')->limit(15)->get();

        return view('school-records::enrollment', [
            'years' => $this->years(),
            'sections' => $sections->pluck('name', 'id')->all(),
            'current' => $section,
            'enrolled' => $enrolled,
            'candidates' => $candidates,
            'chosen' => $this->student_id === '' ? null : Student::query()->find($this->student_id),
            'full' => $section !== null && $section->capacity !== null && $enrolled->count() >= $section->capacity,
            'endStatuses' => [EnrollmentStatus::Withdrawn->value => 'Withdrawn', EnrollmentStatus::Transferred->value => 'Transferred', EnrollmentStatus::Completed->value => 'Completed the year'],
            'writable' => $this->featureIsWritable(),
        ]);
    }
}
