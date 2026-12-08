<?php

declare(strict_types=1);

namespace App\Modules\SchoolConfig\Livewire;

use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\SchoolConfig\SchoolConfigAuthority;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Shared behaviour of the school configuration screens: authorized on mount and on every Livewire request (permission
 * + feature, AuthorizesComponent + FeatureGatedComponent), every action re-checked in its service, refusals shown in
 * plain language. Each page names its permission and feature with access().
 */
trait ConfigPage
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    public ?string $notice = null;

    /** @return array{0: string, 1: string} permission and feature */
    abstract protected function access(): array;

    protected function featureKey(): string
    {
        return $this->access()[1];
    }

    protected function authorizeComponent(): bool
    {
        return app(SchoolConfigAuthority::class)->allows(auth('school')->user(), $this->access());
    }

    protected function user(): SchoolUser
    {
        $user = auth('school')->user();
        abort_unless($user instanceof SchoolUser, 403);

        return $user;
    }

    /** Runs a write; $work returns field errors (empty = success) or throws a refusal. */
    protected function attempt(callable $work, string $success): bool
    {
        $this->requireWritable();
        $this->resetErrorBag();
        $this->notice = null;
        try {
            $errors = $work() ?? [];
        } catch (AuthorizationException $e) {
            $errors = ['form' => $e->getMessage() !== '' ? $e->getMessage() : 'You are not permitted to do this.'];
        } catch (\InvalidArgumentException|\LogicException $e) {
            $errors = ['form' => $e->getMessage()];
        }
        if (is_array($errors) && $errors !== []) {
            foreach ($errors as $field => $message) {
                $this->addError($field, $message);
            }
            if (! isset($errors['form'])) {
                $this->addError('form', 'Please check the highlighted fields.');
            }

            return false;
        }
        $this->notice = $success;
        $this->dispatch('alt-toast', type: 'success', message: $success);

        return true;
    }
}
