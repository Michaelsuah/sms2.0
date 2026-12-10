<?php

declare(strict_types=1);

namespace App\Modules\SchoolConfig\Users;

use App\Modules\Authorization\Access\RoleManager;
use App\Modules\Identity\Activation\AccountActivations;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\SchoolConfig\SchoolConfigAuthority;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use App\Support\Security\AtomicLimit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Staff invitations (§10.1 Users & Roles, §16.2; Prompt 15 task 1). A holder of users.manage creates a STAFF account
 * of the resolved school with a random password nobody knows; the person chooses their own password through a
 * single-use invitation link (D6-5) and sets up two-step login at first sign-in when a role needs it (D-61).
 * Roles are given through RoleManager, so its rules apply unchanged: roles.manage is needed, nobody assigns a role to
 * themselves, every grant is audited (§16.2). Students and parents are not created here (Prompt 16).
 */
final class StaffAccounts
{
    public function __construct(
        private readonly SchoolConfigAuthority $authority,
        private readonly RoleManager $roles,
        private readonly AccountActivations $activations,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<string>  $roleKeys
     * @return array<string, string> errors by field; empty when the account was created and the invitation sent
     */
    public function invite(?Identity $actor, string $name, string $email, string $phone, array $roleKeys, string $reason): array
    {
        $this->authority->require($actor, SchoolConfigAuthority::USERS);
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        $email = mb_strtolower(trim($email));
        $phone = trim($phone);
        $errors = [];
        if ($name === '' || mb_strlen($name) > 191) {
            $errors['name'] = 'Enter the person\'s full name.';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 191) {
            $errors['email'] = 'Enter a valid email address. The invitation is sent there.';
        } elseif (SchoolUser::query()->where('email', $email)->exists()) {
            $errors['email'] = 'Someone in your school already uses this email address.';
        }
        if ($phone !== '' && preg_match('/^\+?[0-9 ]{7,20}$/', $phone) !== 1) {
            $errors['phone'] = 'Enter the phone number with digits only, for example +231 77 000 0000.';
        } elseif ($phone !== '' && SchoolUser::query()->where('phone', $phone)->exists()) {
            $errors['phone'] = 'Someone in your school already uses this phone number.';
        }
        $roles = Role::query()->whereIn('key', $roleKeys)->get();
        if ($roleKeys === [] || $roles->count() !== count(array_unique($roleKeys))) {
            $errors['roles'] = 'Choose at least one role.';
        }
        if (mb_strlen(trim($reason)) < 5) {
            $errors['reason'] = 'Say why this person needs access (at least 5 characters).';
        }
        if ($errors !== []) {
            return $errors;
        }
        // P15-F11 (Prompt 15 security review S15-6): invitations per administrator per hour, counted atomically. The
        // number is an implementation recommendation (config), not a product rule.
        $limit = (int) config('alt.staff_invitations.per_administrator_per_hour', 20);
        if (AtomicLimit::exceeded('staff-invite:'.$actor->schoolTenantId().':'.$actor->identityId(), $limit, 3600)) {
            $this->audit->record('identity.invitation_rate_limited', AuditSubject::of('tenant', (string) $actor->schoolTenantId()), domain: AuditDomain::School,
                actor: AuditActor::fromUser($actor));

            return ['form' => 'You have sent many invitations in the last hour. Wait a while before sending more.'];
        }

        $user = DB::connection('tenant')->transaction(function () use ($actor, $name, $email, $phone, $roles, $reason) {
            $user = new SchoolUser;
            $user->forceFill(['user_type' => 'staff', 'name' => $name, 'email' => $email, 'phone' => $phone === '' ? null : $phone,
                'password' => Str::password(40), 'status' => 'active', 'activation_required' => true])->save();
            $this->audit->record('identity.account.created', $user, after: ['type' => 'staff', 'roles' => $roles->pluck('key')->all()], reason: $reason, domain: AuditDomain::School);
            foreach ($roles as $role) {
                $this->roles->assignRole($actor, $user, $role, $reason);
            }

            return $user;
        });

        $this->activations->issue($user, AccountActivations::INVITATION, AuditActor::fromUser($actor), deferred: true);

        return [];
    }
}
