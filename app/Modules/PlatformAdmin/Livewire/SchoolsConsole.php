<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Livewire;

use App\Modules\PlatformAdmin\Support\PlatformSchools;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/**
 * Platform console home: the schools on the platform and their aggregates by county and district (§8.2, §8.5, PLT-01,
 * GEO-05, AC3). Figures that need data from school databases or later modules are placeholders naming their prompt;
 * nothing is invented (§30.3, Prompt 12 task 5).
 */
#[Title('Platform console')]
final class SchoolsConsole extends ConsoleScreen
{
    protected function permissions(): array
    {
        return SchoolsTable::PERMISSIONS;
    }

    public function render(PlatformSchools $schools): View
    {
        return view('platform-admin::livewire.schools-console', ['totals' => $schools->aggregates([])]);
    }
}
