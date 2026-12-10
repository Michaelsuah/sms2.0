<?php

declare(strict_types=1);

namespace App\Modules\Subjects\Livewire;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\Classes\Livewire\RecordsPage;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\Subjects\Actions\Subjects;
use App\Modules\Subjects\Models\Subject;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The school subject catalog (§10.3; CLS-01; P15-F4). subjects.manage. No national curriculum is built in. */
#[Layout('platform-admin::layout')]
#[Title('Subjects')]
final class SubjectsPage extends Component
{
    use RecordsPage;

    public string $code = '';

    public string $name = '';

    /** @var list<string> */
    public array $levels = [];

    public string $edit_id = '';

    public string $edit_name = '';

    /** @var list<string> */
    public array $edit_levels = [];

    public string $year = '';

    protected function pagePermission(): string
    {
        return Authority::SUBJECTS;
    }

    public function mount(): void
    {
        $this->year = $this->defaultYearId();
    }

    /** Fills the form from a curriculum subject that is not in the catalog yet. */
    public function prefill(string $code, string $name): void
    {
        $this->requireWritable();
        $this->code = mb_substr($code, 0, 32);
        $this->name = mb_substr($name, 0, 80);
    }

    public function add(Subjects $subjects): void
    {
        if ($this->attempt(fn () => $subjects->add($this->user(), $this->code, $this->name, $this->levels), 'The subject is added.')) {
            $this->reset(['code', 'name', 'levels']);
        }
    }

    public function edit(string $id): void
    {
        $this->requireWritable();
        $s = Subject::query()->findOrFail($id);
        [$this->edit_id, $this->edit_name, $this->edit_levels] = [$s->id, $s->name, $s->levelIds()];
    }

    public function update(Subjects $subjects): void
    {
        if ($this->attempt(fn () => $subjects->update($this->user(), Subject::query()->findOrFail($this->edit_id), $this->edit_name, $this->edit_levels), 'The subject is saved.')) {
            $this->reset(['edit_id', 'edit_name', 'edit_levels']);
        }
    }

    public function retire(string $id, bool $retired, Subjects $subjects): void
    {
        $this->attempt(fn () => $subjects->retire($this->user(), Subject::query()->findOrFail($id), $retired), $retired ? 'The subject is no longer taught.' : 'The subject is taught again.');
    }

    public function render(Subjects $subjects): View
    {
        return view('school-records::subjects', [
            'subjects' => Subject::query()->orderBy('name')->get(),
            'academicLevels' => collect(app(AcademicCalendar::class)->levels())->mapWithKeys(fn ($l) => [$l->id => $l->name])->all(),
            'years' => $this->years(),
            'gaps' => $this->year === '' ? [] : $subjects->curriculumGaps($this->year),
            'writable' => $this->featureIsWritable(),
        ]);
    }
}
