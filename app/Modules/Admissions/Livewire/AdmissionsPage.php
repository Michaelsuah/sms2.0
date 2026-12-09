<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Livewire;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\Admissions\Actions\Admissions;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Admissions\Models\ApplicantStatus;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\CustomFields\CustomFields;
use App\Modules\Students\Livewire\SchoolStudentPage;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Applicant & Admissions Management (§10.2; STU-04): record an application, move it through review, offer, accept or
 * reject, and register an accepted applicant through the Learner Identity flow. admissions.manage + the Admissions
 * feature (centrally activated). The resolved school only.
 */
#[Layout('platform-admin::layout')]
#[Title('Admissions')]
final class AdmissionsPage extends Component
{
    use SchoolStudentPage;
    use WithPagination;

    public string $filter = 'open';

    /** @var array<string, mixed> */
    public array $form = ['first_name' => '', 'middle_name' => '', 'last_name' => '', 'date_of_birth' => '', 'sex' => '', 'guardian_name' => '',
        'guardian_phone' => '', 'academic_level_id' => '', 'academic_year_id' => '', 'custom' => []];

    /** @var array<string, string> notes per applicant id */
    public array $notes = [];

    protected function pagePermission(): string
    {
        return StudentAuthority::ADMISSIONS;
    }

    protected function errorPrefix(): string
    {
        return 'form.';
    }

    public function receive(Admissions $admissions): void
    {
        if ($this->attempt(fn () => $admissions->receive($this->user(), $this->form), 'The application is recorded.')) {
            $this->form = array_map(fn ($v) => is_array($v) ? [] : '', $this->form);
        }
    }

    public function move(string $id, string $to, Admissions $admissions): void
    {
        $applicant = Applicant::query()->findOrFail($id);
        $status = ApplicantStatus::tryFrom($to);
        if ($status === null) {
            return;
        }
        if ($this->attempt(fn () => $admissions->move($this->user(), $applicant, $status, $this->notes[$id] ?? null), 'The application is now: '.$status->label().'.', 'notes.'.$id.'.')) {
            unset($this->notes[$id]);
        }
    }

    public function render(CustomFields $fields): View
    {
        $query = Applicant::query()->orderByDesc('created_at');
        $query = match ($this->filter) {
            'open' => $query->whereIn('status', [ApplicantStatus::Received->value, ApplicantStatus::UnderReview->value, ApplicantStatus::Offered->value]),
            'accepted' => $query->where('status', ApplicantStatus::Accepted->value),
            'rejected' => $query->where('status', ApplicantStatus::Rejected->value),
            default => $query,
        };

        return view('students::admissions', [
            'applicants' => $query->paginate(20),
            'fields' => $fields->active('applicant'),
            'levels' => collect(app(AcademicCalendar::class)->levels())->mapWithKeys(fn ($l) => [$l->id => $l->name])->all(),
            'years' => app(AcademicCalendar::class)->yearOptions(),
            'canRegister' => $this->can(StudentAuthority::REGISTER),
            'writable' => $this->featureIsWritable(),
        ]);
    }
}
