<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Access\RoleManager;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Passwords\PasswordPolicy;
use App\Modules\Identity\Support\SchoolScope;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use Illuminate\Console\Command;

/**
 * Creates an identity from the command line (Prompt 06): the first platform administrator of a new installation,
 * and accounts for local testing. The password is typed (hidden) or read from standard input; it is never an
 * option, so it never appears in shell history or the process list. Roles must already exist (Prompt 07 seeds them).
 * Every new account must enrol MFA at its first sign-in when its domain or roles require it (D-61).
 */
final class CreateUserCommand extends Command
{
    protected $signature = 'identity:create-user
        {domain : platform, governance or school}
        {--email= : Email address (required for platform and governance)}
        {--name= : Full name}
        {--school= : School code (school accounts)}
        {--type=staff : staff, student or parent (school accounts)}
        {--username= : Username (school accounts)}
        {--phone= : Phone number (SMS fallback, parent sign-in)}
        {--role=* : Existing role key(s) to assign}
        {--password-stdin : Read the password from standard input}';

    protected $description = 'Create a platform, governance or school account (the password is never passed as an option)';

    public function handle(SchoolScope $schools, AuditLogger $audit): int
    {
        $domain = (string) $this->argument('domain');

        if (! in_array($domain, ['platform', 'governance', 'school'], true)) {
            $this->error('The domain must be platform, governance or school.');

            return self::FAILURE;
        }

        $password = $this->option('password-stdin') ? trim((string) stream_get_contents(STDIN)) : (string) $this->secret('Password');
        $check = validator(['password' => $password, 'password_confirmation' => $password], ['password' => PasswordPolicy::rules()]);

        if ($check->fails()) {
            $this->error($check->errors()->first('password'));

            return self::FAILURE;
        }

        $attributes = array_filter([
            'name' => (string) $this->option('name'),
            'email' => $this->option('email') === null ? null : mb_strtolower((string) $this->option('email')),
            'phone' => $this->option('phone'),
            'password' => $password,
            'status' => 'active',
        ], fn ($v) => $v !== null && $v !== '');
        $roles = (array) $this->option('role');

        if ($domain !== 'school') {
            if (! isset($attributes['email'], $attributes['name'])) {
                $this->error('--email and --name are required.');

                return self::FAILURE;
            }

            // §16.3: school-reporting roles need a verified link, which a new account cannot have (code review S8).
            $reporting = CentralRole::query()->whereIn('key', $roles)->where('domain', $domain)
                ->where(fn ($q) => $q->where('key', RoleManager::GOVERNANCE_DUAL_ROLE)
                    ->orWhereHas('permissions', fn ($p) => $p->whereIn('key', Permissions::SCHOOL_REPORTING_PERMISSIONS)))->pluck('key')->all();

            if ($reporting !== []) {
                $this->error('These roles need a verified link to a school account first: '.implode(', ', $reporting).'.');

                return self::FAILURE;
            }

            $user = CentralUser::query()->create([...$attributes, 'domain' => $domain]);
            $roleIds = CentralRole::query()->whereIn('key', $roles)->where('domain', $domain)->pluck('id');
            $user->roles()->sync($roleIds);
            foreach (CentralRole::query()->whereIn('id', $roleIds)->pluck('key') as $key) {
                $audit->record('authorization.role_assigned', $user, after: ['role' => $key], reason: 'Created with identity:create-user',
                    domain: $user->authGuard()->auditDomain(), actor: AuditActor::system('Console'));
            }
            $audit->record('identity.account.created', $user, after: ['domain' => $domain, 'roles' => $roles], domain: $user->authGuard()->auditDomain(), actor: AuditActor::system('Console'));
            $this->info("Created {$domain} account {$user->id}. MFA set-up is required at first sign-in.");

            return $roleIds->count() === count($roles) ? self::SUCCESS : $this->missingRoles();
        }

        $tenant = Tenant::query()->where('school_code', strtoupper((string) $this->option('school')))->first();

        if ($tenant === null) {
            $this->error('No school has that code.');

            return self::FAILURE;
        }

        $result = $schools->run($tenant, function () use ($attributes, $roles, $audit) {
            $user = SchoolUser::query()->create([...$attributes, 'user_type' => (string) $this->option('type'), 'username' => $this->option('username')]);
            $roleIds = Role::query()->whereIn('key', $roles)->pluck('id');
            $allowed = Permissions::USER_TYPE_PERMISSIONS[$user->user_type] ?? null;

            // Students and parents hold portal roles only (code review S2).
            if ($allowed !== null && Role::query()->whereIn('id', $roleIds)->whereHas('permissions', fn ($p) => $p->whereNotIn('key', $allowed))->exists()) {
                throw new \InvalidArgumentException('Students and parents can only hold portal roles.');
            }

            $user->roles()->sync($roleIds);
            foreach (Role::query()->whereIn('id', $roleIds)->pluck('key') as $key) {
                $audit->record('authorization.role_assigned', $user, after: ['role' => $key], reason: 'Created with identity:create-user',
                    domain: $user->authGuard()->auditDomain(), actor: AuditActor::system('Console'));
            }
            $audit->record('identity.account.created', $user, after: ['type' => $user->user_type, 'roles' => $roles], domain: $user->authGuard()->auditDomain(), actor: AuditActor::system('Console'));

            return [$user->id, $roleIds->count() === count($roles)];
        });

        if ($result === null) {
            $this->error('That school cannot be opened now.');

            return self::FAILURE;
        }

        $this->info("Created school account {$result[0]}.");

        return $result[1] ? self::SUCCESS : $this->missingRoles();
    }

    private function missingRoles(): int
    {
        $this->warn('Some role keys do not exist and were not assigned (roles are seeded in Prompt 07).');

        return self::FAILURE;
    }
}
