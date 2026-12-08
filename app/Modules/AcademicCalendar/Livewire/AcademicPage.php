<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Livewire;

use App\Modules\AcademicCalendar\Actions\AcademicAuthority;
use App\Modules\AcademicCalendar\Actions\AcademicRefused;
use App\Modules\AcademicCalendar\Api\StructureLocked;
use App\Modules\AcademicCalendar\Api\StructureNotUsable;
use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\SchoolUser;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Shared behaviour of the academic calendar screens: the resolved school's staff with academic.structure_manage (or
 * the correction approver permission where a page says so), the academic_year feature permitting it, every action
 * re-checked in the service. Refusals are shown in plain language, never as a stack trace (§30).
 */
trait AcademicPage
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    public ?string $notice = null;

    protected function featureKey(): string
    {
        return AcademicAuthority::FEATURE;
    }

    protected function authorizeComponent(): bool
    {
        return app(AcademicAuthority::class)->allows(auth('school')->user(), AcademicAuthority::MANAGE);
    }

    protected function user(): SchoolUser
    {
        $user = auth('school')->user();
        abort_unless($user instanceof SchoolUser, 403);

        return $user;
    }

    protected function canManage(): bool
    {
        return app(AcademicAuthority::class)->allows(auth('school')->user(), AcademicAuthority::MANAGE);
    }

    /** Runs a write action and turns refusals into messages. Returns true when it succeeded. */
    protected function attempt(callable $work, ?string $success = null): bool
    {
        $this->requireWritable();
        $this->resetErrorBag();
        $this->notice = null;
        try {
            $work();
        } catch (AcademicRefused $e) {
            foreach ($e->errors as $field => $message) {
                $this->addError($field, $message);
            }
            $this->addError('form', $e->getMessage());

            return false;
        } catch (StructureLocked $e) {
            $this->addError('form', $e->getMessage());

            return false;
        } catch (AuthorizationException $e) {
            $this->addError('form', $e->getMessage() !== '' ? $e->getMessage() : 'You are not permitted to do this.');

            return false;
        } catch (StructureNotUsable|\InvalidArgumentException|\LogicException $e) {
            // Maker-checker framework refusals ("no longer pending", "already decided") are plain-language messages.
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
