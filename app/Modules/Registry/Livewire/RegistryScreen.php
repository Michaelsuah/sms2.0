<?php

declare(strict_types=1);

namespace App\Modules\Registry\Livewire;

use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryAuthority;
use App\Modules\Registry\Codes\RegistryRefused;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Base of the registry and governance-assignment screens (Prompt 10 task 9). Authorized on mount and on every Livewire
 * request (platform domain + permission + feature state), and every change is re-authorized by the service it calls.
 * Every screen says the registry is AfroLandTech-maintained (EV-05 safe interim behaviour).
 */
#[Layout('registry::layout')]
abstract class RegistryScreen extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    public ?string $notice = null;

    /** @var list<string> */
    public array $warnings = [];

    protected function permission(): string
    {
        return RegistryAuthority::REGISTRY;
    }

    protected function featureKey(): string
    {
        return $this->permission() === RegistryAuthority::REGISTRY ? 'platform.geography' : 'governance.assignments';
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('platform')->user();

        return $user instanceof CentralUser && app(RegistryAuthority::class)->allows($user, $this->permission());
    }

    protected function actor(): RegistryActor
    {
        $user = auth('platform')->user();

        return RegistryActor::user($user instanceof CentralUser ? $user : throw new AuthenticationException);
    }

    /** Runs a change; a refusal becomes a plain-language error on $errorKey instead of an error page. */
    protected function attempt(Closure $change, string $done, string $errorKey = 'form'): bool
    {
        $this->notice = null;
        $this->warnings = [];
        $this->resetErrorBag();
        $this->requireWritable();

        try {
            $result = $change();
        } catch (RegistryRefused $refused) {
            $this->addError($errorKey, $refused->getMessage());

            return false;
        }

        if (is_object($result) && property_exists($result, 'warnings')) {
            /** @var list<string> $warnings */
            $warnings = $result->warnings;
            $this->warnings = $warnings;
        } elseif (is_array($result)) {
            $this->warnings = array_values(array_filter($result, 'is_string'));
        }
        $this->notice = $done;

        return true;
    }

    /** A search term for LIKE with its wildcards escaped (security review S10-8). */
    protected function likeTerm(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($value));
    }

    /** A filter code kept only when it has the exact form ($digits digits); anything else means "no filter". */
    protected function codeFilter(string $value, int $digits): string
    {
        return preg_match('/^\d{'.$digits.'}$/', $value) === 1 ? $value : '';
    }

    /** A YYYY-MM-DD field; empty means today. An unreadable date is refused, never read as "today". */
    protected function day(?string $value): CarbonImmutable
    {
        $value = trim((string) $value);
        if ($value === '') {
            return CarbonImmutable::now('UTC')->startOfDay();
        }

        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC') : false;

        return $day instanceof CarbonImmutable && $day->format('Y-m-d') === $value ? $day : throw new RegistryRefused('Enter the date as YYYY-MM-DD.');
    }
}
