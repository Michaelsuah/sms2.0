<?php

declare(strict_types=1);

namespace Tests\Fixtures\FeatureManagement;

use App\Modules\Authorization\Policies\ModulePolicy;
use App\Modules\Authorization\Scope\ScopeTarget;
use App\Modules\Identity\Contracts\Identity;

/** The sample module's policy, written as later module prompts write theirs (feature + permission + scope). */
final class SampleLoanPolicy extends ModulePolicy
{
    public function manage(Identity $user, ?ScopeTarget $target = null): bool
    {
        return $this->allows($user, 'library.manage', $target);
    }

    public function view(Identity $user, ?ScopeTarget $target = null): bool
    {
        return $this->allows($user, 'library.manage', $target, 'view');
    }
}
