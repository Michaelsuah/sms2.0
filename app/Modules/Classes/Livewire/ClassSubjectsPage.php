<?php

declare(strict_types=1);

namespace App\Modules\Classes\Livewire;

use App\Modules\Classes\Actions\ClassSubjects;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Models\ClassSubjectAssignment;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\Staff\Api\TeachingStaff;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Subjects\Actions\Subjects;
use App\Modules\Subjects\Models\Subject;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Teachers by class: the subjects of a class and who teaches each (§10.3 Class-Subject Management; CLS-01). These
 * assignments are the subject teacher's access scope (§10.3.1). class_subjects.assign.
 */
#[Layout('platform-admin::layout')]
#[Title('Teachers by class')]
final class ClassSubjectsPage extends Component
{
    use RecordsPage;

    public string $year = '';

    public string $section = '';

    /** Form: the subject row being edited, and its action (assign | change | end). */
    public string $subject_id = '';

    public string $mode = '';

    public string $staff_id = '';

    public string $effective_from = '';

    public string $reason = '';

    protected function pagePermission(): string
    {
        return Authority::CLASS_SUBJECTS;
    }

    public function mount(): void
    {
        $this->year = $this->defaultYearId();
        $this->effective_from = now('UTC')->toDateString();
    }

    public function updatedYear(): void
    {
        $this->reset(['section', 'subject_id', 'mode']);
    }

    public function open(string $subjectId, string $mode): void
    {
        $this->requireWritable();
        $this->resetErrorBag();
        [$this->subject_id, $this->mode, $this->staff_id, $this->reason] = [$subjectId, in_array($mode, ['assign', 'change', 'end'], true) ? $mode : 'assign', '', ''];
        $this->effective_from = now('UTC')->toDateString();
    }

    public function submit(ClassSubjects $service): void
    {
        $ok = $this->attempt(function () use ($service) {
            $section = ClassSection::query()->findOrFail($this->section);
            $subject = Subject::query()->findOrFail($this->subject_id);
            $current = ClassSubjectAssignment::query()->where('class_section_id', $section->id)->where('subject_id', $subject->id)->whereNull('effective_to')->first();
            match ($this->mode) {
                'assign' => $service->assign($this->user(), $section, $subject, StaffMember::query()->findOrFail($this->staff_id), $this->effective_from, $this->reason),
                'change' => $service->changeTeacher($this->user(), $current ?? abort(404), StaffMember::query()->findOrFail($this->staff_id), $this->effective_from, $this->reason),
                'end' => $service->end($this->user(), $current ?? abort(404), $this->effective_from, $this->reason),
                default => null,
            };
        }, 'Saved. Access follows the new assignment at once.');
        if ($ok) {
            $this->reset(['subject_id', 'mode', 'staff_id', 'reason']);
        }
    }

    public function render(Subjects $subjects, TeachingStaff $teaching): View
    {
        $sections = $this->year === '' ? collect() : ClassSection::query()->where('academic_year_id', $this->year)->orderBy('name')->get();
        $section = $this->section === '' ? null : ClassSection::query()->with('level')->find($this->section);
        $assignments = $section === null ? collect() : ClassSubjectAssignment::query()->where('class_section_id', $section->id)
            ->with(['staff', 'subject'])->orderByDesc('effective_from')->get();

        return view('school-records::class-subjects', [
            'years' => $this->years(),
            'sections' => $sections->pluck('name', 'id')->all(),
            'current' => $section,
            'offered' => $section === null ? collect() : $subjects->offeredIn($section),
            'open' => $assignments->whereNull('effective_to')->keyBy('subject_id'),
            'history' => $assignments->whereNotNull('effective_to'),
            'teachers' => $teaching->all()->mapWithKeys(fn (StaffMember $s) => [$s->id => $s->listName().' ('.$s->employee_number.')'])->all(),
            'writable' => $this->featureIsWritable(),
        ]);
    }
}
