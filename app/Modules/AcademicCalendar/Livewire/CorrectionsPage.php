<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Livewire;

use App\Modules\AcademicCalendar\Actions\AcademicAuthority;
use App\Modules\AcademicCalendar\Actions\StructureCorrections;
use App\Modules\AcademicCalendar\Models\StructureCorrectionRequest;
use App\Modules\Identity\Livewire\RequiresRecentConfirmation;
use App\Modules\Identity\Support\AuthGuard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Corrections of locked structures (§9.11.5, D-60 row 10; ACS-05): previous and new configuration side by side,
 * requester, approver, times and reasons. Approvers (academic.structure_correction_approve) approve or reject; the
 * requester can withdraw. Approving re-asks for the password when the last confirmation is older than the limit
 * (Q-078). The service refuses the requester as approver whatever the screen shows.
 */
#[Layout('platform-admin::layout')]
#[Title('Structure corrections')]
final class CorrectionsPage extends Component
{
    use AcademicPage;
    use RequiresRecentConfirmation;

    public string $decision_reason = '';

    protected function authorizeComponent(): bool
    {
        return app(AcademicAuthority::class)->allowsAny(auth('school')->user());
    }

    public function approve(string $id, StructureCorrections $corrections): void
    {
        $this->requireWritable();
        if (! $this->recentlyConfirmed(AuthGuard::School)) {
            return;
        }
        $correction = StructureCorrectionRequest::query()->findOrFail($id);
        if ($this->attempt(fn () => $corrections->approve($this->user(), $correction, $this->decision_reason), 'Correction '.$correction->reference.' is approved and applied.')) {
            $this->decision_reason = '';
        }
    }

    public function reject(string $id, StructureCorrections $corrections): void
    {
        $this->requireWritable();
        if (! $this->recentlyConfirmed(AuthGuard::School)) {
            return;
        }
        $correction = StructureCorrectionRequest::query()->findOrFail($id);
        if ($this->attempt(fn () => $corrections->reject($this->user(), $correction, $this->decision_reason), 'Correction '.$correction->reference.' is not approved. The structure is unchanged.')) {
            $this->decision_reason = '';
        }
    }

    public function withdraw(string $id, StructureCorrections $corrections): void
    {
        $correction = StructureCorrectionRequest::query()->findOrFail($id);
        $this->attempt(fn () => $corrections->cancel($this->user(), $correction, 'Withdrawn by the requester'), 'Correction '.$correction->reference.' is withdrawn.');
    }

    public function render(StructureCorrections $corrections): View
    {
        $rows = StructureCorrectionRequest::query()->with(['structure.year'])->orderByDesc('requested_at')->limit(50)->get();
        foreach ($rows as $row) {
            $corrections->sync($row);
        }
        $authority = app(AcademicAuthority::class);
        $user = auth('school')->user();

        return view('academic-calendar::corrections', [
            'corrections' => $rows,
            'canApprove' => $authority->allows($user, AcademicAuthority::APPROVE),
            'canRequest' => $authority->allows($user, AcademicAuthority::MANAGE),
            'me' => $user?->getAuthIdentifier(),
            'writable' => $this->featureIsWritable(),
        ]);
    }
}
