<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Livewire;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Livewire authorization (Prompt 07 task 8, security plan §2.3): every Livewire action is a public endpoint. A
 * component using this trait is authorized when it is created (mount) AND at the start of every later request
 * (hydrate), i.e. before any property update or action runs. IDs the client must not change are #[Locked].
 * Actions that touch a specific record still call their policy with that record.
 */
trait AuthorizesComponent
{
    /** True when the current user may use this component at all (permission, domain; feature state via policy). */
    abstract protected function authorizeComponent(): bool;

    public function mountAuthorizesComponent(): void
    {
        $this->enforceComponentAuthorization();
    }

    public function hydrateAuthorizesComponent(): void
    {
        $this->enforceComponentAuthorization();
    }

    private function enforceComponentAuthorization(): void
    {
        if (! $this->authorizeComponent()) {
            throw new AuthorizationException('You are not permitted to use this page.');
        }
    }
}
