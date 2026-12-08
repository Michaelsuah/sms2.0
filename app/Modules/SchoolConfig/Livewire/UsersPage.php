<?php

declare(strict_types=1);

namespace App\Modules\SchoolConfig\Livewire;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Access\RoleManager;
use App\Modules\Identity\Admin\IdentityAdministration;
use App\Modules\Identity\Livewire\RequiresRecentConfirmation;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\SchoolConfig\SchoolConfigAuthority;
use App\Modules\SchoolConfig\Users\StaffAccounts;
use App\Support\Audit\AuditDomain;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Staff accounts of the school (§10.1, §16.2; Prompt 15 task 1, built on Prompt 07): invite staff, give and remove
 * roles (roles.manage), suspend or reinstate (identity.administer). Role changes and suspensions ask for the password
 * again when the last confirmation is old (Q-078). Every rule is enforced by the services (RoleManager,
 * IdentityAdministration, StaffAccounts), whatever this screen shows.
 */
#[Layout('platform-admin::layout')]
#[Title('Staff accounts')]
final class UsersPage extends Component
{
    use ConfigPage;
    use RequiresRecentConfirmation;
    use WithPagination;

    public string $search = '';

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    /** @var array<int, string> */
    public array $roles = [];

    public string $reason = '';

    /** Role change for one account. */
    public string $target = '';

    public string $role = '';

    protected function access(): array
    {
        return SchoolConfigAuthority::USERS;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function invite(StaffAccounts $accounts): void
    {
        if (! $this->recentlyConfirmed(AuthGuard::School)) {
            $this->requireWritable();

            return;
        }
        if ($this->attempt(fn () => $accounts->invite($this->user(), $this->name, $this->email, $this->phone, array_values($this->roles), $this->reason),
            'Invitation sent to '.trim($this->email).'. The person chooses their password from the link.')) {
            $this->reset(['name', 'email', 'phone', 'roles', 'reason']);
        }
    }

    public function assignRole(RoleManager $manager): void
    {
        if (! $this->recentlyConfirmed(AuthGuard::School)) {
            $this->requireWritable();

            return;
        }
        $this->attempt(function () use ($manager) {
            $user = $this->staff($this->target);
            $role = Role::query()->where('key', $this->role)->first() ?? throw new \InvalidArgumentException('Choose a role.');
            $manager->assignRole($this->user(), $user, $role, $this->reason !== '' ? $this->reason : 'Role given on the staff accounts page');

            return [];
        }, 'Role given.');
    }

    public function removeRole(string $userId, string $roleKey, RoleManager $manager): void
    {
        if (! $this->recentlyConfirmed(AuthGuard::School)) {
            $this->requireWritable();

            return;
        }
        $this->attempt(function () use ($manager, $userId, $roleKey) {
            $role = Role::query()->where('key', $roleKey)->firstOrFail();
            $manager->removeRole($this->user(), $this->staff($userId), $role, 'Role removed on the staff accounts page');

            return [];
        }, 'Role removed.');
    }

    public function suspend(string $userId, IdentityAdministration $admin): void
    {
        if (! $this->recentlyConfirmed(AuthGuard::School)) {
            $this->requireWritable();

            return;
        }
        $this->attempt(function () use ($admin, $userId) {
            $admin->suspend($this->user(), $this->staff($userId), 'Suspended on the staff accounts page');

            return [];
        }, 'Account suspended. The person is signed out everywhere.');
    }

    public function reinstate(string $userId, IdentityAdministration $admin): void
    {
        if (! $this->recentlyConfirmed(AuthGuard::School)) {
            $this->requireWritable();

            return;
        }
        $this->attempt(function () use ($admin, $userId) {
            $admin->reinstate($this->user(), $this->staff($userId), 'Reinstated on the staff accounts page');

            return [];
        }, 'Account reinstated.');
    }

    public function render(RoleManager $manager, Permissions $permissions): View
    {
        $me = $this->user();
        $term = trim($this->search);

        return view('school-config::users', [
            'users' => SchoolUser::query()->where('user_type', 'staff')->with('roles')
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($term, '%_').'%')->orWhere('email', 'like', '%'.addcslashes($term, '%_').'%')))
                ->orderBy('name')->paginate(25),
            'roleOptions' => Role::query()->orderBy('name')->pluck('name', 'key')->all(),
            'canRoles' => $manager->mayManage($me, AuditDomain::School),
            'canAdminister' => $permissions->has($me, 'identity.administer'),
            'me' => $me->id,
            'writable' => $this->featureIsWritable(),
        ]);
    }

    /** A staff account of THIS school only (the tenant connection is the resolved school). */
    private function staff(string $id): SchoolUser
    {
        return SchoolUser::query()->where('user_type', 'staff')->findOrFail($id);
    }
}
