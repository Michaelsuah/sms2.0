<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Access;

use App\Modules\Authorization\Approvals\ApprovalOperation;
use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\Authorization\Models\Permission;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use App\Support\Security\SecurityAlerts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The only way roles are created and permissions or roles are granted and revoked (§16, §16.2, §16.3, AUZ-02, AUZ-06,
 * ADR 0010 §5). Every change is authorized on the server and audited in the domain of the role (§16.2 "Every
 * permission grant/revoke ... is captured in the audit log").
 *
 * Authority:
 *   school roles      — a school staff identity of the SAME school holding roles.manage;
 *   platform roles    — a platform identity holding admins.manage;
 *   governance roles  — a platform identity holding governance.users_manage (§8.4.1: governance users and their scope
 *                       are created by AfroLandTech; governance roles never manage each other).
 *
 * Rules (IMPL-REC except where cited):
 *   - New roles start with no permissions (§16.2 least privilege).
 *   - A role is held only in its own domain: a platform role never goes to a governance identity and the reverse;
 *     school roles exist only in school databases. The one cross-domain case is the Principal (§16.3), modelled as a
 *     linked governance identity: principal_reporting is assignable only to a governance identity with a VERIFIED
 *     link (Q-074). Every other second-domain assignment is rejected.
 *   - Nobody assigns a role to themselves, and nobody adds a segregated permission, a D-60 approver permission or
 *     support access to a role they hold (self-escalation, isSelfGrantRestricted(); §16.2, §11.8, Q-102).
 *   - Students and parents hold only portal permissions; school accounts are changed only in their own school.
 *   - Every change needs a reason (at least 5 characters).
 *   - A role's requires_mfa flag follows its permissions (Q-073); D-61 baseline roles stay flagged (Role::booted).
 *   - A school never loses its last holder of roles.manage or users.manage (Q-147 (a), P15-F10;
 *     AdministrationContinuity).
 */
final class RoleManager
{
    public const GOVERNANCE_DUAL_ROLE = 'principal_reporting';

    public function __construct(private readonly AuditLogger $audit, private readonly Permissions $permissions) {}

    public function createRole(Identity $actor, AuditDomain $domain, string $key, string $name, string $reason): Role|CentralRole
    {
        if (preg_match('/^[a-z][a-z0-9_]{2,63}$/', $key) !== 1 || trim($name) === '') {
            throw new InvalidArgumentException('A role needs a key (lower-case letters, digits, underscores) and a name.');
        }

        $this->requireAuthority($actor, $domain);
        $this->requireReason($reason);

        if ($domain === AuditDomain::School) {
            if (Role::query()->where('key', $key)->exists()) {
                throw new InvalidArgumentException('A role with this key already exists.');
            }
            $role = new Role;
            $role->forceFill(['key' => $key, 'name' => $name, 'requires_mfa' => false, 'is_template' => false])->save();
        } else {
            if (CentralRole::query()->where('key', $key)->exists()) {
                throw new InvalidArgumentException('A role with this key already exists.');
            }
            $role = new CentralRole;
            $role->forceFill(['key' => $key, 'domain' => $domain->value, 'name' => $name, 'is_template' => false])->save();
        }

        $this->record('authorization.role_created', $role, $domain, $actor, $reason, after: ['key' => $key, 'permissions' => []]);

        return $role;
    }

    public function grantPermission(Identity $actor, Role|CentralRole $role, string $key, string $reason): void
    {
        $domain = $this->domainOfRole($role);
        $this->requireAuthority($actor, $domain);
        $this->requireReason($reason);
        $definition = PermissionCatalog::get($domain, $key);
        $permission = $this->permissionRow($role, $domain, $key);

        if (self::isSelfGrantRestricted($domain, $key) && $this->actorHoldsRole($actor, $role)) {
            throw new AuthorizationException('This permission must be granted to your role by someone else.');
        }

        if ($role->permissions()->whereKey($permission->getKey())->exists()) {
            return;
        }

        $role->permissions()->attach($permission->getKey(), ['granted_by' => $actor->identityId()]);
        $this->refreshMfaFlag($role);

        // Every segregated grant is also a security event for review (Q-104 interim, security review S7-3).
        if ($definition->segregated) {
            app(SecurityAlerts::class)->raise('authorization.segregated_granted', ['domain' => $domain->value, 'permission' => $key, 'role' => $role->key]);
        }
        $this->record('authorization.permission_granted', $role, $domain, $actor, $reason,
            after: ['permission' => $key, 'segregated' => $definition->segregated, 'requires_mfa' => (bool) $role->requires_mfa]);
    }

    public function revokePermission(Identity $actor, Role|CentralRole $role, string $key, string $reason): void
    {
        $domain = $this->domainOfRole($role);
        $this->requireAuthority($actor, $domain);
        $this->requireReason($reason);
        $permission = $this->permissionRow($role, $domain, $key);

        $detached = $role instanceof Role
            ? app(AdministrationContinuity::class)->guarded(function () use ($role, $key, $permission) {
                app(AdministrationContinuity::class)->requireAfterPermissionRevoke((string) $role->getKey(), $key);

                return $role->permissions()->detach($permission->getKey());
            })
            : $role->permissions()->detach($permission->getKey());

        if ($detached === 0) {
            return;
        }

        $this->refreshMfaFlag($role);
        $this->record('authorization.permission_revoked', $role, $domain, $actor, $reason, before: ['permission' => $key]);
    }

    public function assignRole(Identity $actor, Identity $user, Role|CentralRole $role, string $reason): void
    {
        $domain = $this->domainOfRole($role);
        $this->requireAuthority($actor, $domain);
        $this->requireReason($reason);
        $this->requireSameDomain($user, $role, $domain);

        if ($actor::class === $user::class && $actor->identityId() === $user->identityId()) {
            throw new AuthorizationException('Nobody can assign a role to themselves.');
        }

        if ($user->roles()->whereKey($role->getKey())->exists()) {
            return;
        }

        $user->roles()->attach($role->getKey(), ['granted_by' => $actor->identityId()]);
        $this->permissions->flush();
        // A role that can approve D-60 operations or holds a segregated permission is a security event (Prompt 15
        // security review S15-2): one administrator could otherwise create a second account and make it their checker
        // unnoticed. Whether such an approver should be refused outright is Q-144.
        $sensitive = $role->permissions()->pluck('key')->filter(fn (string $key) => self::isSelfGrantRestricted($domain, $key))->values()->all();
        if ($sensitive !== []) {
            app(SecurityAlerts::class)->raise('authorization.privileged_role_assigned', ['domain' => $domain->value, 'role' => $role->key, 'permissions' => implode(',', $sensitive)]);
        }
        $this->record('authorization.role_assigned', $user->auditSubject(), $domain, $actor, $reason,
            after: ['role' => $role->key, 'requires_mfa' => (bool) $role->requires_mfa, ...($sensitive !== [] ? ['sensitive_permissions' => $sensitive] : [])]);
    }

    public function removeRole(Identity $actor, Identity $user, Role|CentralRole $role, string $reason): void
    {
        $domain = $this->domainOfRole($role);
        $this->requireAuthority($actor, $domain);
        $this->requireReason($reason);
        $this->requireSameDomain($user, $role, $domain);

        $detached = $role instanceof Role
            ? app(AdministrationContinuity::class)->guarded(function () use ($user, $role) {
                app(AdministrationContinuity::class)->requireAfterRoleRemoval($user->identityId(), (string) $role->getKey());

                return $user->roles()->detach($role->getKey());
            })
            : $user->roles()->detach($role->getKey());

        if ($detached === 0) {
            return;
        }

        $this->permissions->flush();
        $this->record('authorization.role_removed', $user->auditSubject(), $domain, $actor, $reason, before: ['role' => $role->key]);
    }

    /**
     * Permissions nobody may add to a role they hold themselves (Q-102 safe default, code review S3): segregated
     * permissions (§16.2), every D-60 approver permission (a requester must never make themselves a checker) and
     * support access (§16.1 "granted individually and audited").
     */
    public static function isSelfGrantRestricted(AuditDomain $domain, string $key): bool
    {
        if (PermissionCatalog::find($domain, $key)?->segregated === true) {
            return true;
        }

        $approverKeys = array_map(fn (ApprovalOperation $op) => $op->domain()->value.':'.$op->approverPermission(), ApprovalOperation::cases());

        return in_array($domain->value.':'.$key, [...$approverKeys, 'platform:billing.verify', 'platform:support.access'], true);
    }

    /** May $actor manage roles of $domain? Also used by screens to decide what to offer (never the control itself). */
    public function mayManage(Identity $actor, AuditDomain $domain): bool
    {
        $actorDomain = Permissions::domainOf($actor);

        return match ($domain) {
            AuditDomain::School => $actorDomain === AuditDomain::School && $actor->authGuard()->userType() === 'staff'
                && $this->permissions->has($actor, 'roles.manage'),
            AuditDomain::Platform => $actorDomain === AuditDomain::Platform && $this->permissions->has($actor, 'admins.manage'),
            AuditDomain::Governance => $actorDomain === AuditDomain::Platform && $this->permissions->has($actor, 'governance.users_manage'),
            AuditDomain::Public => false,
        };
    }

    private function requireAuthority(Identity $actor, AuditDomain $domain): void
    {
        if (! $this->mayManage($actor, $domain)) {
            throw new AuthorizationException('You are not permitted to manage these roles.');
        }
    }

    private function requireReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new InvalidArgumentException('A reason is required.');
        }
    }

    private function requireSameDomain(Identity $user, Role|CentralRole $role, AuditDomain $domain): void
    {
        if (Permissions::domainOf($user) !== $domain || ($role instanceof Role) !== ($user instanceof SchoolUser)) {
            throw new AuthorizationException('A role can only be held in its own authorization domain (§16.3).');
        }

        // A school account is changed only inside its own resolved school (TEN-03).
        if ($user instanceof SchoolUser && ($user->schoolTenantId() === null || $user->schoolTenantId() !== app(TenantContext::class)->tenantId())) {
            throw new AuthorizationException('This account belongs to another school.');
        }

        // Students and parents only hold portal permissions (§16.1, §16.2; code review S2).
        $allowed = Permissions::USER_TYPE_PERMISSIONS[$user->authGuard()->userType()] ?? null;

        if ($allowed !== null && $role instanceof Role && $role->permissions()->whereNotIn('key', $allowed)->exists()) {
            throw new AuthorizationException('Students and parents can only hold portal roles.');
        }

        // Any governance role carrying the school-reporting permissions (not only principal_reporting) needs a verified
        // link to a school account (§16.3; security review S7-2).
        $reporting = $role instanceof CentralRole && ($role->key === self::GOVERNANCE_DUAL_ROLE
            || $role->permissions()->whereIn('key', Permissions::SCHOOL_REPORTING_PERMISSIONS)->exists());

        if ($reporting && ! Permissions::hasVerifiedSchoolLink($user)) {
            throw new AuthorizationException('The Principal reporting role needs a verified link to the Principal\'s school account (§16.3).');
        }
    }

    private function domainOfRole(Role|CentralRole $role): AuditDomain
    {
        return $role instanceof Role ? AuditDomain::School : AuditDomain::from($role->domain);
    }

    private function permissionRow(Role|CentralRole $role, AuditDomain $domain, string $key): Permission|CentralPermission
    {
        PermissionCatalog::get($domain, $key);
        $row = $role instanceof Role
            ? Permission::query()->where('key', $key)->whereNull('retired_at')->first()
            : CentralPermission::query()->where('domain', $domain->value)->where('key', $key)->whereNull('retired_at')->first();

        return $row ?? throw new InvalidArgumentException("The permission \"{$key}\" is not in this database's catalog yet; run authorization:sync.");
    }

    private function actorHoldsRole(Identity $actor, Role|CentralRole $role): bool
    {
        return ($role instanceof Role) === ($actor instanceof SchoolUser) && $actor->roles()->whereKey($role->getKey())->exists();
    }

    private function refreshMfaFlag(Role|CentralRole $role): void
    {
        if ($role instanceof Role) {
            $flag = Role::isD61Key($role->key) || $role->permissions()->whereNull('retired_at')->where('requires_mfa', true)->exists();
            $role->forceFill(['requires_mfa' => $flag])->save();
        } else {
            $role->save();
        }

        $this->permissions->flush();
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function record(string $action, Model|AuditSubject $subject, AuditDomain $domain, Identity $actor, string $reason, array $before = [], array $after = []): void
    {
        $this->audit->record($action, $subject, before: $before, after: $after, reason: $reason, domain: $domain, actor: AuditActor::fromUser($actor));
    }
}
