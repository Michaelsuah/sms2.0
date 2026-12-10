<?php

declare(strict_types=1);

namespace App\Modules\ClassSponsors\Livewire;

use App\Modules\Authorization\Scope\ReportType;
use App\Modules\Classes\Livewire\RecordsPage;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\ClassSponsors\Actions\Sponsors;
use App\Modules\ClassSponsors\Models\ClassSponsorAssignment;
use App\Modules\ClassSponsors\Models\SponsorType;
use App\Modules\SchoolConfig\Settings\SchoolSettings;
use App\Modules\Staff\Api\TeachingStaff;
use App\Modules\Staff\Models\StaffMember;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Class Sponsors and Assistant Sponsors (§10.3.1; CLS-02). sponsors.assign. Classes without an active Class Sponsor are
 * flagged. An assistant has no report permission until each one is granted here (defaults are none).
 */
#[Layout('platform-admin::layout')]
#[Title('Class Sponsors')]
final class SponsorsPage extends Component
{
    use RecordsPage;

    public string $year = '';

    /** Open form: section id and mode (primary | change | assistant | end:<assignment id> | grants:<assignment id>). */
    public string $section = '';

    public string $mode = '';

    public string $staff_id = '';

    public string $effective_from = '';

    public string $reason = '';

    protected function pagePermission(): string
    {
        return Authority::SPONSORS;
    }

    public function mount(): void
    {
        $this->year = $this->defaultYearId();
        $this->effective_from = now('UTC')->toDateString();
    }

    public function open(string $sectionId, string $mode): void
    {
        $this->requireWritable();
        $this->resetErrorBag();
        [$this->section, $this->mode, $this->staff_id, $this->reason] = [$sectionId, $mode, '', ''];
        $this->effective_from = now('UTC')->toDateString();
    }

    public function submit(Sponsors $sponsors): void
    {
        $ok = $this->attempt(function () use ($sponsors) {
            $section = ClassSection::query()->findOrFail($this->section);
            $staff = fn () => StaffMember::query()->findOrFail($this->staff_id);
            match (true) {
                $this->mode === 'primary' => $sponsors->assign($this->user(), $section, $staff(), SponsorType::Primary, $this->effective_from, $this->reason),
                $this->mode === 'assistant' => $sponsors->assign($this->user(), $section, $staff(), SponsorType::Assistant, $this->effective_from, $this->reason),
                $this->mode === 'change' => $sponsors->changePrimary($this->user(), $section, $staff(), $this->effective_from, $this->reason),
                str_starts_with($this->mode, 'end:') => $sponsors->end($this->user(), $this->assignment(substr($this->mode, 4)), $this->effective_from, $this->reason),
                default => throw new RecordRefused('Choose what to do: assign a sponsor or an assistant, change or end.'),
            };
        }, 'Saved. Access follows the active assignment at once.');
        if ($ok) {
            $this->reset(['section', 'mode', 'staff_id', 'reason']);
        }
    }

    /** Grants or revokes one report type × action for an assistant (the reason field is required either way). */
    public function toggleGrant(string $assignmentId, string $report, string $action, Sponsors $sponsors): void
    {
        $assignment = $this->assignment($assignmentId);
        $type = ReportType::tryFrom($report) ?? abort(404);
        $has = $assignment->grants()->whereNull('revoked_at')->where('report_type', $type->value)->where('action', $action)->exists();
        $this->attempt(fn () => $has ? $sponsors->revoke($this->user(), $assignment, $type, $action, $this->reason)
            : $sponsors->grant($this->user(), $assignment, $type, $action, $this->reason), $has ? 'The permission is removed.' : 'The permission is granted.');
    }

    public function toggleMultiple(SchoolSettings $settings, AuditLogger $audit): void
    {
        $this->attempt(function () use ($settings, $audit) {
            app(Authority::class)->require(auth('school')->user(), Authority::SPONSORS);
            $now = ! $settings->allowsMultipleSponsorships();
            $settings->put(SchoolSettings::CLASSES, [...$settings->get(SchoolSettings::CLASSES), 'multiple_sponsorships' => $now]);
            $audit->record('sponsors.multiple_setting_changed', null, before: ['allowed' => ! $now], after: ['allowed' => $now], domain: AuditDomain::School);
        }, 'The setting is saved.');
    }

    private function assignment(string $id): ClassSponsorAssignment
    {
        return ClassSponsorAssignment::query()->findOrFail($id);
    }

    public function render(TeachingStaff $teaching, SchoolSettings $settings): View
    {
        $sections = $this->year === '' ? collect() : ClassSection::query()->where('academic_year_id', $this->year)->with('level')->orderBy('name')->get();
        $assignments = ClassSponsorAssignment::query()->whereIn('class_section_id', $sections->pluck('id')->all())
            ->with(['staff', 'grants' => fn ($q) => $q->whereNull('revoked_at')])->orderByDesc('effective_from')->get()->groupBy('class_section_id');

        return view('school-records::sponsors', [
            'years' => $this->years(),
            'sections' => $sections,
            'assignments' => $assignments,
            'unsponsored' => $this->year === '' ? collect() : Sponsors::unsponsored($this->year)->modelKeys(),
            'teachers' => $teaching->all()->mapWithKeys(fn (StaffMember $s) => [$s->id => $s->listName().' ('.$s->employee_number.')'])->all(),
            'reports' => [ReportType::Master->value => 'Master Grade Sheets', ReportType::Periodic->value => 'Periodic Grade Sheets / Report Cards', ReportType::Final->value => 'Final Yearly Grade Sheets / Report Cards'],
            'actions' => ReportType::ACTIONS,
            'multiple' => $settings->allowsMultipleSponsorships(),
            'writable' => $this->featureIsWritable(),
        ]);
    }
}
