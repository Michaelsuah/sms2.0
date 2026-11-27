<?php

declare(strict_types=1);

namespace Tests\Fixtures\Authorization;

use App\Modules\Authorization\Policies\ModulePolicy;
use App\Modules\Authorization\Scope\ScopeTarget;
use App\Modules\Identity\Contracts\Identity;

/** A module policy as later prompts write them (Prompt 21 builds the real grade-sheet policy). */
final class GradeSheetPolicy extends ModulePolicy
{
    public function act(Identity $user, ScopeTarget $target): bool
    {
        return $this->allows($user, (string) $target->reportType?->permission((string) $target->action), $target, 'view');
    }

    public function enterMarks(Identity $user, ScopeTarget $target): bool
    {
        return $this->allows($user, 'grades.enter', $target);
    }

    public function ownPayslip(Identity $user, ScopeTarget $target): bool
    {
        return $this->allows($user, 'payroll.own_payslip', $target, 'view');
    }
}
