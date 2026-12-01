<?php

declare(strict_types=1);

namespace App\Livewire\Ui\Table;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Every DataTable is a public Livewire endpoint (security review SEC9-02): its authorizeTable() runs when the table is
 * created (mount) AND at the start of every later request (hydrate), before any property update or action. A table
 * cannot opt out: authorizeTable() is abstract in DataTable. Livewire runs trait hooks named mount<Trait>/hydrate<Trait>
 * automatically, so a subclass's own mount() or hydrate() does not replace this check.
 */
trait EnforcesTableAuthorization
{
    public function mountEnforcesTableAuthorization(): void
    {
        $this->enforceTableAuthorization();
    }

    public function hydrateEnforcesTableAuthorization(): void
    {
        $this->enforceTableAuthorization();
    }

    private function enforceTableAuthorization(): void
    {
        if (! $this->authorizeTable()) {
            throw new AuthorizationException('You are not permitted to use this list.');
        }
    }
}
