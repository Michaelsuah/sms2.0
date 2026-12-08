<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Livewire;

use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Mapping\Actions\LocationRefused;
use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Onboarding\Actions\OnboardingRefused;
use App\Modules\Onboarding\Provisioning\ProvisioningRefused;
use App\Modules\Registry\Codes\RegistryRefused;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Base of the platform console and onboarding screens (Prompt 12, PLT-01). Authorized on mount and on every Livewire
 * request (platform domain + one of permissions() + feature state of featureKey()), and every change is
 * re-authorized by the service it calls. A refusal becomes a plain-language message, never an error page (§30.3).
 */
#[Layout('platform-admin::layout')]
abstract class ConsoleScreen extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    public ?string $notice = null;

    /** @var list<string> */
    public array $warnings = [];

    /** @return list<string> any one of these permissions opens the screen */
    abstract protected function permissions(): array;

    /** Tenant & School Management; foundation screens (support, audit, backups) override it. */
    protected function featureKey(): string
    {
        return 'platform.tenancy';
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('platform')->user();

        return $user instanceof CentralUser && app(OnboardingAuthority::class)->allowsAny($user, ...$this->permissions());
    }

    /**
     * Livewire runs a component's mount() before the trait's mount hook, so a screen that loads a record in mount()
     * calls this first: an unauthorized person always gets 403, never a 404 that tells which codes exist.
     */
    protected function authorizeBeforeLookup(): void
    {
        if (! $this->authorizeComponent()) {
            throw new AuthorizationException('You are not permitted to use this page.');
        }
    }

    protected function actor(): CentralUser
    {
        $user = auth('platform')->user();

        return $user instanceof CentralUser ? $user : throw new AuthenticationException;
    }

    protected function can(string $permission): bool
    {
        return app(OnboardingAuthority::class)->allows(auth('platform')->user() instanceof CentralUser ? auth('platform')->user() : null, $permission);
    }

    /** Runs a change; a refusal becomes a plain-language error on $errorKey. */
    protected function attempt(Closure $change, string $done, string $errorKey = 'form'): bool
    {
        $this->notice = null;
        $this->warnings = [];
        $this->resetErrorBag();
        $this->requireWritable();

        try {
            $change();
        } catch (OnboardingRefused|ProvisioningRefused|RegistryRefused|LifecycleRefused $refused) {
            $this->addError($errorKey, $refused->getMessage());

            return false;
        } catch (LocationRefused $refused) {
            foreach ($refused->errors as $field => $message) {
                $this->addError($field, $message);
            }
            $this->addError($errorKey, $refused->getMessage());

            return false;
        }

        $this->notice = $done;
        $this->dispatch('alt-toast', type: 'success', message: $done);

        return true;
    }

    /** A search term for LIKE with its wildcards escaped. */
    protected function likeTerm(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($value));
    }
}
