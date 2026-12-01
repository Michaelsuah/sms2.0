<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Livewire;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Activation\FeatureChangeRefused;
use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Models\FeatureChangeRequest;
use App\Modules\FeatureManagement\Requests\ChangeRequestService;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureStateResolver;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The school's view (§8.4.1 "sees its active modules and requests changes", Prompt 08 task 10). Read-only for the
 * states: the school never changes them (§22). It only submits a request for AfroLandTech to decide. The school is
 * always the user's own resolved school; nothing in the request names a school (§18.4).
 */
#[Layout('features::layout')]
#[Title('Our modules')]
final class SchoolModules extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    public string $featureKey = '';

    public string $change = 'activate';

    public string $reason = '';

    public ?string $notice = null;

    protected function featureKey(): string
    {
        return 'platform.features';
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('school')->user();

        return $user instanceof SchoolUser && app(Permissions::class)->has($user, ChangeRequestService::PERMISSION);
    }

    public function submit(): void
    {
        $this->requireWritable();
        $this->notice = null;
        try {
            app(ChangeRequestService::class)->submit($this->user(), $this->featureKey, $this->change, $this->reason);
        } catch (FeatureChangeRefused $refused) {
            $this->addError('request', $refused->getMessage());

            return;
        }

        $this->reason = '';
        $this->notice = 'Your request has been sent to AfroLandTech.';
    }

    public function withdraw(string $id): void
    {
        $this->requireWritable();
        $request = FeatureChangeRequest::query()->where('tenant_id', app(TenantContext::class)->requireTenantId())->findOrFail($id);
        try {
            app(ChangeRequestService::class)->withdraw($this->user(), $request);
        } catch (FeatureChangeRefused $refused) {
            $this->addError('request', $refused->getMessage());
        }
    }

    public function render(CatalogRepository $catalog, RuntimeFeatureGate $gate): View
    {
        $tenant = Tenant::query()->findOrFail(app(TenantContext::class)->requireTenantId());
        $modules = [];
        foreach ($catalog->features() as $feature) {
            // Only what the school can have: released base and centrally activated entries of the school domain.
            if ($feature->activation_class === ActivationClass::Platform || ! FeatureStateResolver::released($feature)) {
                continue;
            }
            $modules[] = ['feature' => $feature, 'state' => $gate->stateFor($tenant, $feature->key)];
        }

        return view('features::livewire.school-modules', [
            'modules' => $modules,
            'requestable' => array_filter($modules, fn ($m) => $m['feature']->activation_class === ActivationClass::Central),
            'requests' => FeatureChangeRequest::query()->where('tenant_id', $tenant->id)->orderByDesc('created_at')->limit(50)->get(),
            'active' => FeatureState::Active,
        ]);
    }

    private function user(): SchoolUser
    {
        $user = auth('school')->user();

        return $user instanceof SchoolUser ? $user : throw new AuthenticationException;
    }
}
