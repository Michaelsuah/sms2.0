<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Livewire;

use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Activation\FeatureChangeRefused;
use App\Modules\FeatureManagement\Activation\PlatformAuthority;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Base of the platform feature-management screens (Prompt 08 task 9, provisional styling until Prompt 09). Every
 * screen is authorized on mount and on every Livewire request (permission: AuthorizesComponent; feature
 * platform.features: FeatureGatedComponent), and every action is re-authorized by the service it calls.
 */
#[Layout('features::layout')]
abstract class PlatformScreen extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    public ?string $notice = null;

    protected function permission(): string
    {
        return PlatformAuthority::ACTIVATE;
    }

    protected function featureKey(): string
    {
        return 'platform.features';
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('platform')->user();

        return $user instanceof CentralUser && app(PlatformAuthority::class)->allows($user, $this->permission());
    }

    protected function actor(): CentralUser
    {
        $user = auth('platform')->user();

        return $user instanceof CentralUser ? $user : throw new AuthenticationException;
    }

    /** Runs a change; a refusal becomes a plain-language form error instead of an error page. */
    protected function attempt(Closure $change, string $done, string $errorKey = 'form'): bool
    {
        $this->notice = null;
        $this->requireWritable();

        try {
            $change();
        } catch (FeatureChangeRefused $refused) {
            $this->addError($errorKey, $refused->getMessage().($refused->details === [] ? '' : ' '.implode('; ', $refused->details)));

            return false;
        }

        $this->notice = $done;

        return true;
    }

    protected function tenantByKey(string $key): Tenant
    {
        return Tenant::findByKey($key) ?? abort(404);
    }

    /** "2027-01-15T07:30" from a datetime-local field, read as UTC. Empty = now. */
    protected function moment(?string $value): ?CarbonImmutable
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        try {
            $moment = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $value, 'UTC');
        } catch (\Throwable) {
            $moment = false;
        }

        // Never "now" by accident (security review nit): an unreadable date is refused.
        return $moment instanceof CarbonImmutable ? $moment : throw new FeatureChangeRefused('Enter the date and time as shown (UTC).');
    }
}
