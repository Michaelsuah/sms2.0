<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Livewire\School;

use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Notifications\Engine\NotificationRefused;
use App\Modules\SmsCredits\Ledger\InsufficientCredits;
use App\Modules\SmsCredits\Ledger\LedgerRefused;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Shared behaviour of the school SMS and notification screens: authorized on mount and on every Livewire request
 * (permission + feature), every action re-checked in its service, refusals in plain language (§30.3).
 */
trait SchoolPage
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    public ?string $notice = null;

    protected function user(): SchoolUser
    {
        $user = auth('school')->user();
        abort_unless($user instanceof SchoolUser, 403);

        return $user;
    }

    /** Runs an action; refusals become a form error. */
    protected function attempt(callable $work, string $success): bool
    {
        $this->requireWritable();
        $this->resetErrorBag();
        $this->notice = null;
        try {
            $work();
        } catch (AuthorizationException $e) {
            $this->addError('form', $e->getMessage() !== '' ? $e->getMessage() : 'You are not permitted to do this.');

            return false;
        } catch (InsufficientCredits $e) {
            $this->addError('form', $e->reason === InsufficientCredits::NO_TERM
                ? 'Your school has no current term, so Emergency SMS cannot go beyond your balance. Ask your administrator to set the academic calendar.'
                : "Not enough SMS credits: this needs {$e->cost}, and {$e->available} are available (short by {$e->shortfall()}). Send to fewer people, shorten the message, or ask AfroLandTech for a top-up.");

            return false;
        } catch (NotificationRefused|LedgerRefused|\InvalidArgumentException $e) {
            $this->addError('form', $e->getMessage());

            return false;
        }
        $this->notice = $success;
        $this->dispatch('alt-toast', type: 'success', message: $success);

        return true;
    }
}
