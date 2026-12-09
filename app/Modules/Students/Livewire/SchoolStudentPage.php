<?php

declare(strict_types=1);

namespace App\Modules\Students\Livewire;

use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\LearnerIdentity\Ids\LearnerIdentityRefused;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Actions\StudentRefused;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Shared behaviour of the Prompt 16 school screens: the resolved school's staff holding the page's permission, the
 * page's feature permitting it (checked on mount and on every Livewire request), every action re-checked in its
 * service. Refusals are shown in plain language, never as a stack trace (§30).
 */
trait SchoolStudentPage
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    public ?string $notice = null;

    abstract protected function pagePermission(): string;

    protected function featureKey(): string
    {
        return match ($this->pagePermission()) {
            StudentAuthority::ADMISSIONS => StudentAuthority::ADMISSIONS_FEATURE,
            StudentAuthority::CONFIGURE => StudentAuthority::CONFIG_FEATURE,
            default => StudentAuthority::FEATURE,
        };
    }

    protected function authorizeComponent(): bool
    {
        return app(StudentAuthority::class)->allows(auth('school')->user(), $this->pagePermission());
    }

    /** Prefix of the form's wire:model paths, so a service's field error shows beside its field. */
    protected function errorPrefix(): string
    {
        return '';
    }

    protected function user(): SchoolUser
    {
        $user = auth('school')->user();
        abort_unless($user instanceof SchoolUser, 403);

        return $user;
    }

    protected function can(string $permission): bool
    {
        return app(StudentAuthority::class)->allows(auth('school')->user(), $permission);
    }

    /** Runs a write action and turns refusals into messages. Returns true when it succeeded. */
    protected function attempt(callable $work, ?string $success = null, ?string $prefix = null): bool
    {
        $this->requireWritable();
        $this->resetErrorBag();
        $this->notice = null;
        try {
            $work();
        } catch (StudentRefused $e) {
            foreach ($e->errors as $field => $message) {
                $this->addError(($prefix ?? $this->errorPrefix()).$field, $message);
            }
            $this->addError('form', $e->getMessage());

            return false;
        } catch (LearnerIdentityRefused|\InvalidArgumentException|\LogicException $e) {
            $this->addError('form', $e->getMessage());

            return false;
        } catch (AuthorizationException $e) {
            $this->addError('form', $e->getMessage() !== '' ? $e->getMessage() : 'You are not permitted to do this.');

            return false;
        }
        if ($success !== null) {
            $this->notice = $success;
            $this->dispatch('alt-toast', type: 'success', message: $success);
        }

        return true;
    }
}
