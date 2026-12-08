<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Sessions\RequestSession;
use App\Modules\Identity\Support\AuthGuard;

/**
 * Re-authentication inside a Livewire ACTION (§18.5 "re-authentication for sensitive actions", AUT-03, Q-078:
 * approvals and role or permission grants). Route middleware (identity.recent) runs only when the page loads; a
 * Livewire action is a later request to /livewire/update, so a sensitive action checks again itself.
 *
 * Use: if (! $this->recentlyConfirmed(AuthGuard::School)) { return; } — the person is sent to the confirmation page
 * and comes back to this page afterwards. Nothing is done until they have confirmed within the last
 * alt.auth.session.recent_auth_minutes.
 */
trait RequiresRecentConfirmation
{
    protected function recentlyConfirmed(AuthGuard $guard): bool
    {
        $session = RequestSession::of(request());
        if (AuthSession::for($session)->recentlyConfirmed($guard)) {
            return true;
        }

        $session->put('url.intended', url()->previous());
        $session->flash('status', 'For your security, confirm it is you before continuing.');
        $this->redirectRoute($guard->route('confirm'));

        return false;
    }
}
