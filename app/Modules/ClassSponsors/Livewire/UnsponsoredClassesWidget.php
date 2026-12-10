<?php

declare(strict_types=1);

namespace App\Modules\ClassSponsors\Livewire;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\Classes\Support\OpenYear;
use App\Modules\ClassSponsors\Actions\Sponsors;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * "Classes without a Class Sponsor" on the School Administrator dashboard (§10.3.1: "a class without an active Class
 * Sponsor is flagged on the administrator dashboard"; CLS-02). sponsors.assign, class_sponsors feature.
 */
#[Lazy]
final class UnsponsoredClassesWidget extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    protected function featureKey(): string
    {
        return 'class_sponsors';
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('school')->user();

        return $user instanceof SchoolUser && $user->schoolTenantId() !== null && $user->schoolTenantId() === app(TenantContext::class)->tenantId()
            && app(Permissions::class)->has($user, 'sponsors.assign');
    }

    public function placeholder(): View
    {
        return view('dashboard::widgets.loading', ['title' => 'Classes without a Class Sponsor']);
    }

    public function render(): View
    {
        $year = OpenYear::current();

        return view('school-records::widgets.unsponsored', [
            'year' => $year,
            'classes' => $year === null ? collect() : Sponsors::unsponsored($year->id),
        ]);
    }
}
