<?php

declare(strict_types=1);

namespace App\Modules\Students\Livewire;

use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentStatus;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The school's students (§10.2 Student Management; STU-01): search by name, Student ID or Learner ID, filter by
 * status. The resolved school only. The search text never goes into the URL (§24: it may be a learner's name).
 */
#[Layout('platform-admin::layout')]
#[Title('Students')]
final class StudentsPage extends Component
{
    use SchoolStudentPage;
    use WithPagination;

    public string $search = '';

    public string $status = '';

    protected function pagePermission(): string
    {
        return StudentAuthority::VIEW;
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $query = Student::query()->orderBy('last_name')->orderBy('first_name');
        $search = trim($this->search);
        if ($search !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($search, 0, 80)).'%';
            $query->where(fn ($q) => $q->where('student_id', strtoupper($search))->orWhere('learner_id', strtoupper($search))
                ->orWhere('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('preferred_name', 'like', $like));
        }
        // D17-1: a teacher sees only the learners of their assigned classes (one query, never a check per row).
        $user = auth('school')->user();
        abort_unless($user instanceof SchoolUser, 403);
        app(StudentAuthority::class)->restrict($query, $user);
        if (StudentStatus::tryFrom($this->status) !== null) {
            $query->where('status', $this->status);
        }

        return view('students::list', [
            'students' => $query->paginate(25),
            'statuses' => collect(StudentStatus::cases())->mapWithKeys(fn (StudentStatus $s) => [$s->value => $s->label()])->all(),
            'canRegister' => $this->can(StudentAuthority::REGISTER),
        ]);
    }
}
