<?php

declare(strict_types=1);

namespace App\Modules\SchoolConfig\Livewire;

use App\Modules\Authorization\Access\RoleManager;
use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Authorization\Catalog\PermissionDefinition;
use App\Modules\Identity\Livewire\RequiresRecentConfirmation;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\SchoolConfig\SchoolConfigAuthority;
use App\Support\Audit\AuditDomain;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * School roles and the permission catalog (§16.2, §22 "Roles and their permission grants, within the platform
 * permission catalog"; Prompt 15 task 1). The catalog itself is platform-standard and read-only here. New roles start
 * EMPTY (least privilege). Segregated permissions (§16.2: payroll, signatures, exports, holds, device revocation) are
 * marked, and RoleManager refuses to let anyone add a segregated or approver permission to a role they hold. Grants
 * re-ask for the password when the last confirmation is old (Q-078).
 */
#[Layout('platform-admin::layout')]
#[Title('Roles and permissions')]
final class RolesPage extends Component
{
    use ConfigPage;
    use RequiresRecentConfirmation;

    public string $key = '';

    public string $name = '';

    public string $reason = '';

    public string $selected = '';

    public string $permission = '';

    protected function access(): array
    {
        return SchoolConfigAuthority::ROLES;
    }

    public function select(string $roleKey): void
    {
        $this->requireWritable();
        $this->selected = Role::query()->where('key', $roleKey)->value('key') ?? '';
    }

    public function createRole(RoleManager $manager): void
    {
        if (! $this->recentlyConfirmed(AuthGuard::School)) {
            $this->requireWritable();

            return;
        }
        $key = 'custom_'.trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($this->key !== '' ? $this->key : $this->name)), '_');
        if ($this->attempt(function () use ($manager, $key) {
            $manager->createRole($this->user(), AuditDomain::School, mb_substr($key, 0, 64), trim($this->name), $this->reason);

            return [];
        }, 'Role created with no permissions. Add the permissions it needs.')) {
            $this->selected = mb_substr($key, 0, 64);
            $this->reset(['key', 'name']);
        }
    }

    public function grant(RoleManager $manager): void
    {
        if (! $this->recentlyConfirmed(AuthGuard::School)) {
            $this->requireWritable();

            return;
        }
        $this->attempt(function () use ($manager) {
            $manager->grantPermission($this->user(), Role::query()->where('key', $this->selected)->firstOrFail(), $this->permission, $this->reason);

            return [];
        }, 'Permission added.');
    }

    public function revoke(string $permissionKey, RoleManager $manager): void
    {
        if (! $this->recentlyConfirmed(AuthGuard::School)) {
            $this->requireWritable();

            return;
        }
        $this->attempt(function () use ($manager, $permissionKey) {
            $manager->revokePermission($this->user(), Role::query()->where('key', $this->selected)->firstOrFail(), $permissionKey,
                $this->reason !== '' ? $this->reason : 'Removed on the roles page');

            return [];
        }, 'Permission removed.');
    }

    public function render(): View
    {
        $catalog = collect(PermissionCatalog::forDomain(AuditDomain::School))->sortBy('key')->values();
        $role = $this->selected === '' ? null : Role::query()->with('permissions')->where('key', $this->selected)->first();

        return view('school-config::roles', [
            'roles' => Role::query()->withCount('permissions')->orderByDesc('is_template')->orderBy('name')->get(),
            'role' => $role,
            'held' => $role?->permissions->pluck('key')->all() ?? [],
            'catalog' => $catalog,
            'grantable' => $catalog->reject(fn (PermissionDefinition $p) => in_array($p->key, $role?->permissions->pluck('key')->all() ?? [], true))
                ->mapWithKeys(fn (PermissionDefinition $p) => [$p->key => $p->key.' — '.$p->description.($p->segregated ? ' (segregated)' : '')])->all(),
            'writable' => $this->featureIsWritable(),
        ]);
    }
}
