<?php

declare(strict_types=1);

namespace App\Modules\Students\Livewire;

use App\Modules\Admissions\Actions\Admissions;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Guardians\Models\StudentGuardian;
use App\Modules\LearnerIdentity\Matching\MaskedCandidate;
use App\Modules\LearnerIdentity\Matching\OwnRecord;
use App\Modules\LearnerIdentity\Service\ReuseDecision;
use App\Modules\LearnerIdentity\Service\VerificationMethod;
use App\Modules\Students\Actions\Registration;
use App\Modules\Students\Actions\RegistrationInput;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\CustomFields\CustomFields;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The registrar flow (Prompt 16 task 9; §10.2.2 C): enter the details → the identity check → masked possible matches
 * → the registrar confirms "the same learner" (with how it was verified) or "a new learner" → the IDs are issued by the
 * server. The copy explains why a similar name or date of birth is never enough. The identity check id and the
 * candidate references are #[Locked]; the server checks them again against the stored check.
 */
#[Layout('platform-admin::layout')]
#[Title('Register a learner')]
final class RegisterPage extends Component
{
    use SchoolStudentPage;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $step = 'details';

    #[Locked]
    public ?string $requestId = null;

    #[Locked]
    public ?string $applicantId = null;

    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $candidates = [];

    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $ownRecords = [];

    public string $choice = '';

    public string $method = '';

    public string $note = '';

    public string $presented = '';

    public bool $confirmed = false;

    public bool $confirmedNew = false;

    #[Locked]
    public ?string $registeredId = null;

    /** @var array<string, string> */
    #[Locked]
    public array $issued = [];

    protected function pagePermission(): string
    {
        return StudentAuthority::REGISTER;
    }

    protected function errorPrefix(): string
    {
        return 'form.';
    }

    public function mount(?string $applicant = null): void
    {
        $this->form = self::blank();
        if ($applicant !== null) {
            $record = Applicant::query()->findOrFail($applicant);
            $this->attempt(function () use ($record) {
                $this->form = array_replace(self::blank(), app(Admissions::class)->registrationDraft($this->user(), $record));
                $this->form['guardians'] = $this->form['guardians'] === [] ? self::blank()['guardians'] : $this->form['guardians'];
                $this->applicantId = $record->id;
            });
        }
    }

    public function addGuardianRow(): void
    {
        $this->requireWritable();
        if (count($this->form['guardians']) < 4) {
            $this->form['guardians'][] = ['first_name' => '', 'last_name' => '', 'phone' => '', 'relationship' => '', 'primary' => false];
        }
    }

    public function addExternalRow(): void
    {
        $this->requireWritable();
        if (count($this->form['external_ids']) < 5) {
            $this->form['external_ids'][] = ['authority' => '', 'number' => ''];
        }
    }

    public function check(Registration $registration): void
    {
        $this->attempt(function () use ($registration) {
            $result = $registration->check($this->user(), $this->input());
            $this->requestId = $result->requestId;
            $this->candidates = array_map(fn (MaskedCandidate $c) => [
                'reference' => $c->reference, 'initials' => $c->initials, 'birth_year' => $c->birthYear, 'school' => $c->recentSchool,
                'strength' => $c->strength->value, 'strength_label' => $c->strength->label(), 'reasons' => $c->reasonLabels(), 'here' => $c->registeredHere,
            ], $result->candidates);
            $this->ownRecords = array_map(fn (OwnRecord $r) => (array) $r, $result->ownRecords);
            $this->choice = $this->candidates === [] ? 'new' : '';
            $this->presented = (string) ($this->form['learner_id'] ?? '');
            $this->method = $this->presented !== '' ? VerificationMethod::LearnerIdPresented->value : '';
            $this->confirmed = false;
            $this->confirmedNew = false;
            $this->step = 'confirm';
        });
    }

    public function edit(): void
    {
        $this->requireWritable();
        $this->reset(['requestId', 'candidates', 'ownRecords', 'choice', 'method', 'note', 'confirmed', 'confirmedNew']);
        $this->step = 'details';
    }

    public function register(Registration $registration): void
    {
        if ($this->requestId === null) {
            $this->addError('form', 'Check the learner\'s identity first.');

            return;
        }
        $reuse = null;
        if ($this->choice !== 'new') {
            $candidate = collect($this->candidates)->firstWhere('reference', $this->choice);
            $method = VerificationMethod::tryFrom($this->method);
            if ($candidate === null || $method === null) {
                $this->addError('choice', $candidate === null ? 'Choose the matching learner, or "This is a new learner".' : 'Choose how you verified it is the same learner.');

                return;
            }
            $reuse = new ReuseDecision($this->choice, $method, $this->note, $this->confirmed, $this->presented === '' ? null : $this->presented);
        } elseif ($this->candidates !== [] && ! $this->confirmedNew) {
            $this->addError('confirmedNew', 'Confirm that you checked the possible matches and none of them is this learner.');

            return;
        }

        $this->attempt(function () use ($registration, $reuse) {
            $student = $registration->register($this->user(), $this->input(), (string) $this->requestId, $reuse);
            $this->registeredId = $student->id;
            $this->issued = ['name' => $student->fullName(), 'learner_id' => $student->learner_id, 'student_id' => $student->student_id];
            $this->step = 'done';
        }, 'The learner is registered.');
    }

    public function another(): void
    {
        $this->requireWritable();
        $this->reset(['requestId', 'candidates', 'ownRecords', 'choice', 'method', 'note', 'confirmed', 'confirmedNew', 'registeredId', 'issued', 'applicantId', 'presented']);
        $this->form = self::blank();
        $this->step = 'details';
    }

    public function render(CustomFields $fields): View
    {
        return view('students::register', [
            'fields' => $fields->active('student'),
            'relationships' => StudentGuardian::RELATIONSHIPS,
            'methods' => collect(VerificationMethod::cases())->mapWithKeys(fn (VerificationMethod $m) => [$m->value => $m->label()])->all(),
            'today' => CarbonImmutable::now('UTC')->toDateString(),
        ]);
    }

    private function input(): RegistrationInput
    {
        // The applicant comes from the #[Locked] property only, never from the editable form.
        return RegistrationInput::fromArray(array_replace($this->form, ['applicant_id' => $this->applicantId]));
    }

    /** @return array<string, mixed> */
    private static function blank(): array
    {
        return [
            'first_name' => '', 'middle_name' => '', 'last_name' => '', 'preferred_name' => '', 'date_of_birth' => '', 'sex' => '',
            'admitted_on' => CarbonImmutable::now('UTC')->toDateString(), 'variations' => '', 'learner_id' => '',
            'guardians' => [['first_name' => '', 'last_name' => '', 'phone' => '', 'relationship' => '', 'primary' => true]],
            'previous_school' => ['school_name' => '', 'school_code' => '', 'student_id' => '', 'class' => ''],
            'external_ids' => [], 'custom' => [],
        ];
    }
}
