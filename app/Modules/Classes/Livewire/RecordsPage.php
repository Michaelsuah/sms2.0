<?php

declare(strict_types=1);

namespace App\Modules\Classes\Livewire;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\Classes\Support\OpenYear;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\Classes\Support\SchoolRecordsAuthority;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\SchoolUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Shared behaviour of the Prompt 17 school-record screens (ADR 0022 §6): the resolved school's staff holding the page
 * permission, with that permission's feature permitting it, authorized on mount and on every Livewire request; every
 * action is checked again in its service. Refusals are shown in plain language, never as a stack trace (§30.3). Ids
 * chosen in the page are looked up in the RESOLVED school only, so an id of another school is simply not found.
 */
trait RecordsPage
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    public ?string $notice = null;

    /** The permission that opens the page. */
    abstract protected function pagePermission(): string;

    protected function featureKey(): string
    {
        return SchoolRecordsAuthority::FEATURES[$this->pagePermission()];
    }

    /**
     * Livewire runs a component's mount() before the trait mount hooks, so a page could load (and audit) a record
     * before AuthorizesComponent ran (security review S17-4, code review C17-13). Boot hooks run first, on the first
     * render and on every later request, so the page permission, the school, the account and the feature state are
     * checked before anything else.
     */
    public function bootRecordsPage(): void
    {
        abort_unless($this->authorizeComponent(), 403);
    }

    protected function authorizeComponent(): bool
    {
        return app(SchoolRecordsAuthority::class)->allows(auth('school')->user(), $this->pagePermission());
    }

    protected function can(string $permission): bool
    {
        return app(SchoolRecordsAuthority::class)->allows(auth('school')->user(), $permission);
    }

    protected function user(): SchoolUser
    {
        $user = auth('school')->user();
        abort_unless($user instanceof SchoolUser, 403);

        return $user;
    }

    /** @return array<string, string> year id => label, latest first, through the AcademicCalendar API (§9.11.6) */
    protected function years(): array
    {
        return app(AcademicCalendar::class)->yearOptions();
    }

    protected function defaultYearId(): string
    {
        return OpenYear::current()->id ?? '';
    }

    /** Runs a write action and turns refusals into messages. Returns true when it succeeded. */
    /** @param string $fieldPrefix prefix of the field names the refusal's errors belong to, e.g. "form." for wire:model="form.x" */
    protected function attempt(callable $work, ?string $success = null, string $fieldPrefix = ''): bool
    {
        $this->requireWritable();
        $this->resetErrorBag();
        $this->notice = null;
        try {
            $work();
        } catch (RecordRefused $e) {
            foreach ($e->errors as $field => $message) {
                $this->addError($fieldPrefix.$field, $message);
            }
            $this->addError('form', $e->getMessage());

            return false;
        } catch (AuthorizationException $e) {
            $this->addError('form', $e->getMessage() !== '' ? $e->getMessage() : 'You are not permitted to do this.');

            return false;
        } catch (ModelNotFoundException) {
            $this->addError('form', 'That record was not found in your school. Reload the page.');

            return false;
        } catch (\InvalidArgumentException|\LogicException $e) {
            $this->addError('form', $e->getMessage());

            return false;
        }
        if ($success !== null) {
            $this->notice = $success;
            $this->dispatch('alt-toast', type: 'success', message: $success);
        }

        return true;
    }
}
