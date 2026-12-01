<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Authorization\Models\CentralPermission;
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
 * LOCAL DEVELOPMENT ONLY. Creates one sign-in per main role so a person can explore the interface in a browser
 * (`make demo-accounts`). Nothing is seeded silently: the command runs only when asked, refuses outside local
 * development, and the password is typed (hidden) or read from standard input, never stored in code or options
 * (the "no default account or password" rule of DatabaseSeeder still holds). Safe to run again: existing accounts are
 * kept and their password is changed only with --reset-passwords.
 *
 * It also gives the demo schools a school code when they have none, and a local platform role holding the
 * feature-management permissions (granted individually, §16.1; no template includes them).
 */
final class DemoAccountsCommand extends Command
{
    public const FEATURE_ROLE = 'local_feature_operator';

    /** email => [name, roles] */
    private const PLATFORM = [
        'admin@demo.local' => ['Demo Platform Administrator', ['platform_super_administrator', 'platform_operator', self::FEATURE_ROLE]],
    ];

    private const GOVERNANCE = [
        'ministry@demo.local' => ['Demo Ministry Administrator', ['ministry_administrator']],
        'county@demo.local' => ['Demo County Education Officer', ['county_education_officer']],
    ];

    /** username => [name, user type, roles] */
    private const SCHOOL = [
        'admin' => ['Demo School Administrator', 'staff', ['school_administrator']],
        'principal' => ['Demo Principal', 'staff', ['principal']],
        'teacher' => ['Demo Teacher', 'staff', ['teacher']],
        'bursar' => ['Demo Bursar', 'staff', ['bursar']],
        'registrar' => ['Demo Registrar', 'staff', ['registrar']],
        'librarian' => ['Demo Librarian', 'staff', ['librarian']],
        'student' => ['Demo Student', 'student', ['student']],
        'parent' => ['Demo Parent', 'parent', ['parent']],
    ];

    protected $signature = 'demo:accounts
        {--school=* : School keys to create school accounts in (default demo1 and demo2)}
        {--no-setup : Skip migrations, catalog sync and demo school provisioning}
        {--reset-passwords : Also set the typed password on demo accounts that already exist}
        {--password-stdin : Read the password from standard input}';

    protected $description = 'LOCAL ONLY: create demo sign-ins for each main role (one password you type)';

    /** @var list<array{string, string, string, string}> */
    private array $rows = [];

    public function handle(SchoolScope $schools, AuditLogger $audit): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Demo accounts are for local development only.');

            return self::FAILURE;
        }

        $keys = (array) $this->option('school') ?: ['demo1', 'demo2'];

        if (! $this->option('no-setup')) {
            $this->info('Preparing the databases (migrations, catalogs, demo schools, school roles)…');
            $this->call('migrate', ['--force' => true]);
            $this->call('db:seed', ['--force' => true]);
            $this->call('tenants:migrate');
            $this->call('authorization:sync', ['--tenants' => true]);
        }

        $password = $this->password();
        if ($password === null) {
            return self::FAILURE;
        }

        $this->featureRole();
        foreach (self::PLATFORM as $email => [$name, $roles]) {
            $this->central('platform', $email, $name, $roles, $password, $audit);
        }
        foreach (self::GOVERNANCE as $email => [$name, $roles]) {
            $this->central('governance', $email, $name, $roles, $password, $audit);
        }

        foreach ($keys as $key) {
            $tenant = Tenant::findByKey($key);
            if ($tenant === null) {
                $this->error("No school with key {$key}.");

                return self::FAILURE;
            }
            $code = $this->schoolCode($tenant);
            $done = $schools->run($tenant, fn () => $this->schoolAccounts($tenant, $code, $password, $audit));
            if ($done === null) {
                $this->error("School {$key} cannot be opened now (status or database state).");

                return self::FAILURE;
            }
        }

        $this->newLine();
        $this->table(['Sign in at', 'School code', 'Email / username', 'Roles'], $this->rows);
        $this->line('Every account uses the password you typed. Platform, governance and school administrator, principal');
        $this->line('and bursar accounts set up an authenticator app (MFA) at first sign-in. Use a separate browser profile');
        $this->line('or private window per domain (platform, governance, school). Emails: http://localhost:8025');

        return self::SUCCESS;
    }

    private function password(): ?string
    {
        if ($this->option('password-stdin')) {
            $password = trim((string) stream_get_contents(STDIN));
        } else {
            $password = (string) $this->secret('Password for every demo account (at least 10 characters)');
            if ($password !== (string) $this->secret('Type it again')) {
                $this->error('The two passwords differ.');

                return null;
            }
        }

        $check = validator(['password' => $password, 'password_confirmation' => $password], ['password' => PasswordPolicy::rules()]);
        if ($check->fails()) {
            $this->error($check->errors()->first('password'));

            return null;
        }

        return $password;
    }

    private function featureRole(): void
    {
        $role = CentralRole::query()->firstOrCreate(['key' => self::FEATURE_ROLE],
            ['domain' => 'platform', 'name' => 'Feature operator (local demo)', 'admin_level' => null]);
        $role->permissions()->syncWithoutDetaching(
            CentralPermission::query()->where('domain', 'platform')->whereIn('key', ['features.activate', 'plans.manage'])->pluck('id')->all());
    }

    /** @param list<string> $roles */
    private function central(string $domain, string $email, string $name, array $roles, string $password, AuditLogger $audit): void
    {
        $user = CentralUser::query()->where('email', $email)->first();
        $created = $user === null;
        $user ??= CentralUser::query()->create(['email' => $email, 'name' => $name, 'domain' => $domain, 'password' => $password, 'status' => 'active']);
        $this->resetIfAsked($user, $created, $password);

        $roleIds = CentralRole::query()->whereIn('key', $roles)->where('domain', $domain)->pluck('id')->all();
        $user->roles()->syncWithoutDetaching($roleIds);
        if ($created) {
            $audit->record('identity.account.created', $user, after: ['domain' => $domain, 'roles' => $roles], reason: 'Local demo account (demo:accounts)',
                domain: $user->authGuard()->auditDomain(), actor: AuditActor::system('Console'));
        }

        $this->rows[] = ["http://localhost:8080/{$domain}/login", '—', $email, implode(', ', $roles).($created ? '' : ' (existed)')];
    }

    /** @return true */
    private function schoolAccounts(Tenant $tenant, string $code, string $password, AuditLogger $audit): bool
    {
        foreach (self::SCHOOL as $username => [$name, $type, $roles]) {
            $user = SchoolUser::query()->where('username', $username)->first();
            $created = $user === null;
            $user ??= SchoolUser::query()->create(['username' => $username, 'name' => $name.' ('.$tenant->key.')', 'user_type' => $type,
                'password' => $password, 'status' => 'active']);
            $this->resetIfAsked($user, $created, $password);

            $user->roles()->syncWithoutDetaching(Role::query()->whereIn('key', $roles)->pluck('id')->all());
            if ($created) {
                $audit->record('identity.account.created', $user, after: ['type' => $type, 'roles' => $roles], reason: 'Local demo account (demo:accounts)',
                    domain: $user->authGuard()->auditDomain(), actor: AuditActor::system('Console'));
            }

            $this->rows[] = ['http://localhost:8080/school/login', $code, $username, implode(', ', $roles).($created ? '' : ' (existed)')];
        }

        return true;
    }

    private function resetIfAsked(CentralUser|SchoolUser $user, bool $created, string $password): void
    {
        if (! $created && $this->option('reset-passwords')) {
            $user->forceFill(['password' => $password])->save();
        }
    }

    /** The school's code; a school without one gets its key in capitals (DEMO1), the format sign-in accepts. */
    private function schoolCode(Tenant $tenant): string
    {
        if ($tenant->school_code === null || $tenant->school_code === '') {
            $code = substr(strtoupper((string) preg_replace('/[^A-Za-z0-9-]/', '', $tenant->key)), 0, 8);
            $tenant->forceFill(['school_code' => $code])->save();
        }

        return (string) $tenant->school_code;
    }
}
