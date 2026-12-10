<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\FeatureManagement\Activation\CatalogAdministration;
use App\Modules\FeatureManagement\Activation\PlatformAuthority;
use App\Modules\FeatureManagement\Catalog\FeatureCatalog;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\FeatureManagement\Models\Feature;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Mfa\Totp;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\SchoolScope;
use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Assignments\GovernanceAssignments;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\GovernanceAssignment;
use App\Modules\Registry\Models\GovernanceRole;
use App\Modules\Registry\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoTenantSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * LOCAL DEVELOPMENT ONLY: demo sign-in accounts for clicking through the app (used by the run-demo skill).
 *
 * Not part of db:seed, so the rule "no default account or password is ever seeded" (DatabaseSeeder) still holds for
 * every real installation: this command refuses to run anywhere but the local alt_central database (or the test
 * suite). The password is a published, local-only value. Accounts that must use two-step login (D-61) get a confirmed
 * authenticator with a RANDOM secret per installation; the command prints the secret and the current 6-digit code
 * (--codes prints only the codes). Running it again resets the demo passwords and keeps everything else.
 */
final class DemoAccountsCommand extends Command
{
    public const PASSWORD = 'demo only passphrase';

    public const DOMAIN = 'demo.test';

    /**
     * Local-only roles (like E2eIdentitySeeder's): the super administrator gets every platform permission so the whole
     * platform side (registry, onboarding, features) can be clicked through; the operator gets the onboarding approval
     * so the maker-checker flow (D-60, D12-1) can be shown with two different people.
     */
    private const DEMO_ROLES = [
        'demo_all_platform_permissions' => ['Demo (local): all platform permissions', null],
        'demo_onboarding_approver' => ['Demo (local): onboarding approver', ['onboarding.approve']],
    ];

    /** Central accounts: [domain, local part, name, role keys, governance role or null]. The first is the registry actor. */
    private const CENTRAL = [
        ['platform', 'superadmin', 'Demo Platform Super Administrator', 'platform_super_administrator,demo_all_platform_permissions', null],
        ['platform', 'operator', 'Demo Platform Operator', 'platform_operator,demo_onboarding_approver', null],
        ['platform', 'billing', 'Demo Finance & Billing Officer', 'finance_billing_officer', null],
        ['governance', 'county.officer', 'Demo County Education Officer', 'county_education_officer', GovernanceRole::CountyOfficer],
        ['governance', 'deo', 'Demo District Education Officer', 'district_education_officer', GovernanceRole::Deo],
    ];

    /** School staff: tenant key => [username => [name, role key]]. demo2 has an administrator to show isolation and a registrar (Prompt 16). */
    private const SCHOOL = [
        'demo1' => [
            'admin' => ['Demo School Administrator', 'school_administrator'],
            'principal' => ['Demo Principal', 'principal'],
            'bursar' => ['Demo Bursar', 'bursar'],
            'registrar' => ['Demo Registrar', 'registrar'],
            'teacher' => ['Demo Teacher', 'teacher'],
            // Prompt 17 §13: a second teacher, to be the Assistant Sponsor next to the Class Sponsor.
            'teacher2' => ['Demo Teacher Two', 'teacher'],
        ],
        'demo2' => [
            'admin' => ['Demo2 School Administrator', 'school_administrator'],
            // Prompt 16 §13: a registrar at a second school, to register a learner who already exists at demo1.
            'registrar' => ['Demo2 Registrar', 'registrar'],
        ],
    ];

    protected $signature = 'demo:accounts {--codes : Only print the current two-step login codes}';

    protected $description = 'LOCAL ONLY: create or refresh demo sign-in accounts and print them with their two-step codes';

    private ?RegistryActor $registryActor = null;

    /** @var list<array{area: string, url: string, school: string, login: string, roles: string, secret: ?string}> */
    private array $rows = [];

    public function handle(SchoolScope $schools, MfaRequirement $mfa, Totp $totp, AuditLogger $audit): int
    {
        if (! $this->isLocalDevelopment()) {
            $this->error('Refused: demo accounts exist only in the local development database (or the test suite).');

            return self::FAILURE;
        }

        $create = ! $this->option('codes');
        if ($create) {
            $this->ensureDemoRoles();
        }

        foreach (self::CENTRAL as $i => [$domain, $local, $name, $roleKey, $govRole]) {
            $email = $local.'@'.self::DOMAIN;
            $user = CentralUser::query()->where('email', $email)->first();

            if ($create) {
                $user = $this->centralUser($user, $domain, $email, $name, $roleKey, $audit);
                if ($i === 0) {
                    // The registry is changed by the demo super administrator, through the normal permission check.
                    $this->registryActor = RegistryActor::user($user);
                    $this->ensureRegistry();
                    $this->releaseAsInCodeCatalog($user);
                }
                if ($govRole !== null) {
                    $target = $govRole === GovernanceRole::Deo
                        ? District::query()->where('name', 'Demo District')->value('id')
                        : County::query()->where('name', 'Demo County')->value('id');
                    $this->ensureAssignment($user, $govRole, is_string($target) ? $target : null);
                }
            }
            if ($user === null) {
                continue;
            }

            $this->rows[] = [
                'area' => ucfirst($domain), 'url' => url("/{$domain}/login"), 'school' => '—', 'login' => $email,
                'roles' => $roleKey, 'secret' => $this->secretFor($user, $mfa, $create),
            ];
        }

        foreach (self::SCHOOL as $key => $accounts) {
            $tenant = Tenant::findByKey($key);
            if ($tenant === null || $tenant->school_code === null) {
                $this->warn("School {$key} is not registered yet; run without --codes first.");

                continue;
            }

            $rows = $schools->run($tenant, function () use ($accounts, $create, $mfa, $audit, $tenant) {
                $out = [];
                foreach ($accounts as $username => [$name, $roleKey]) {
                    $user = SchoolUser::query()->where('username', $username)->first();
                    if ($create) {
                        $user = $this->schoolUser($user, $username, $name, $roleKey, $audit);
                    }
                    if ($user !== null) {
                        $out[] = [
                            'area' => 'School ('.$tenant->key.')', 'url' => url('/school/login'), 'school' => (string) $tenant->school_code,
                            'login' => $username, 'roles' => $roleKey, 'secret' => $this->secretFor($user, $mfa, $create),
                        ];
                    }
                }

                return $out;
            });

            if ($rows === null) {
                $this->warn("School {$key} cannot be opened now (check: php artisan tenants:list).");

                continue;
            }
            array_push($this->rows, ...$rows);
        }

        $this->report($totp);

        return self::SUCCESS;
    }

    private function isLocalDevelopment(): bool
    {
        if (app()->environment('testing')) {
            return true;
        }

        $db = DB::connection();

        return app()->isLocal() && $db->getConfig('host') === 'mysql' && $db->getDatabaseName() === 'alt_central';
    }

    /** A demo county and district, and a registry school (with its permanent code) for each demo tenant. */
    private function ensureRegistry(): void
    {
        $actor = $this->registryActor ?? throw new \LogicException('The registry actor is set first.');
        $registry = app(RegistryService::class);
        $county = County::query()->where('name', 'Demo County')->first() ?? $registry->registerCounty($actor, 'Demo County')->record;
        $district = District::query()->where('name', 'Demo District')->first() ?? $registry->registerDistrict($actor, $county->id, 'Demo District')->record;

        foreach (DemoTenantSeeder::KEYS as $i => $key) {
            $tenant = Tenant::findByKey($key);
            if ($tenant === null || $tenant->school_code !== null) {
                continue;
            }
            $name = 'Demo School '.($i + 1);
            $school = School::query()->where('name', $name)->first() ?? $registry->registerSchool($actor, $district->id, $name)->record;
            $tenant->forceFill(['school_code' => $school->code])->save();
        }
    }

    /**
     * A local database created before a prompt released a module still holds it as In development: the catalog sync
     * sets the release status only when it creates an entry, because after that it is a platform decision (§8.7.1,
     * ADR 0011 §3). The gate then fails closed and the module's menus stay hidden. Here, and only in local development,
     * the demo super administrator releases such entries to the status the code catalog gives them, through the normal
     * audited path. Only forward from In development: a released or retired entry is never changed. An entry a developer
     * deliberately set back to In development on the local catalog screen is released again by the next run.
     */
    private function releaseAsInCodeCatalog(CentralUser $actor): void
    {
        if (! app(PlatformAuthority::class)->allows($actor)) {
            $this->warn('The demo super administrator cannot change release status; run php artisan db:seed first.');

            return;
        }

        $lagging = Feature::query()->where('release_status', ReleaseStatus::InDevelopment->value)->pluck('key')
            ->filter(fn (string $key) => FeatureCatalog::find($key)?->initialRelease->isReleased() === true && ! FeatureCatalog::isFixed($key))
            ->values()->all();

        $catalog = app(CatalogAdministration::class);
        foreach ($lagging as $key) {
            $catalog->setReleaseStatus($actor, $key, FeatureCatalog::get($key)->initialRelease,
                'Local demo (demo:accounts): release status as in the code catalog');
        }
        if ($lagging !== []) {
            $this->line('Released as in the code catalog: '.implode(', ', $lagging));
        }
    }

    private function ensureDemoRoles(): void
    {
        foreach (self::DEMO_ROLES as $key => [$name, $permissions]) {
            $role = CentralRole::query()->firstOrCreate(['key' => $key], ['domain' => 'platform', 'name' => $name, 'admin_level' => null]);
            $query = CentralPermission::query()->where('domain', 'platform')->whereNull('retired_at');
            $role->permissions()->sync(($permissions === null ? $query : $query->whereIn('key', $permissions))->pluck('id')->all());
        }
    }

    private function centralUser(?CentralUser $user, string $domain, string $email, string $name, string $roleKey, AuditLogger $audit): CentralUser
    {
        $new = $user === null;
        $user ??= new CentralUser;
        $user->forceFill(['domain' => $domain, 'email' => $email, 'name' => $name, 'password' => self::PASSWORD, 'status' => 'active', 'activation_required' => false])->save();
        $keys = explode(',', $roleKey);
        $roles = CentralRole::query()->whereIn('key', $keys)->where('domain', $domain)->pluck('id', 'key');
        $user->roles()->syncWithoutDetaching($roles->values()->all());
        foreach (array_diff($keys, $roles->keys()->all()) as $missing) {
            $this->warn("Role {$missing} does not exist; run php artisan db:seed first.");
        }
        if ($new) {
            $audit->record('identity.account.created', $user, after: ['domain' => $domain, 'roles' => $keys, 'demo' => true],
                domain: $user->authGuard()->auditDomain(), actor: AuditActor::system('Console'));
        }

        return $user;
    }

    private function schoolUser(?SchoolUser $user, string $username, string $name, string $roleKey, AuditLogger $audit): SchoolUser
    {
        $new = $user === null;
        $user ??= new SchoolUser;
        $user->forceFill(['user_type' => 'staff', 'username' => $username, 'name' => $name, 'password' => self::PASSWORD, 'status' => 'active', 'activation_required' => false])->save();
        $role = Role::query()->where('key', $roleKey)->first();
        if ($role !== null) {
            $user->roles()->syncWithoutDetaching([$role->id]);
        } else {
            $this->warn("School role {$roleKey} does not exist; run php artisan authorization:sync --tenants first.");
        }
        if ($new) {
            $audit->record('identity.account.created', $user, after: ['type' => 'staff', 'roles' => [$roleKey], 'demo' => true],
                domain: $user->authGuard()->auditDomain(), actor: AuditActor::system('Console'));
        }

        return $user;
    }

    private function ensureAssignment(CentralUser $user, GovernanceRole $role, ?string $targetId): void
    {
        if ($targetId === null || GovernanceAssignment::query()->where('central_user_id', $user->id)->whereNull('ended_at')->exists()) {
            return;
        }

        app(GovernanceAssignments::class)->assign($this->registryActor ?? throw new \LogicException('The registry actor is set first.'), $user, $role, $targetId,
            CarbonImmutable::today('UTC'), null, false, 'Local demo account (demo:accounts)');
    }

    /** The authenticator secret of an account that must use two-step login; a confirmed one is created if missing. */
    private function secretFor(Identity $user, MfaRequirement $mfa, bool $create): ?string
    {
        $factor = $user->mfaFactors()->where('type', 'totp')->whereNotNull('confirmed_at')->first();

        if ($factor === null && $create && $mfa->requiredFor($user)) {
            $factor = $user->mfaFactors()->updateOrCreate(['type' => 'totp'], [
                'totp_secret' => app(Totp::class)->newSecret(), 'confirmed_at' => CarbonImmutable::now('UTC'), 'last_used_timestep' => null,
            ]);
        }

        $secret = $factor?->getAttribute('totp_secret');

        return is_string($secret) ? $secret : null;
    }

    private function report(Totp $totp): void
    {
        $left = 30 - (CarbonImmutable::now()->getTimestamp() % 30);

        if ($this->option('codes')) {
            $this->table(['Login', 'Password', 'School code', 'Code now'], array_map(fn ($r) => [
                $r['login'], self::PASSWORD, $r['school'], $r['secret'] === null ? '(not needed)' : $totp->currentCode($r['secret']),
            ], $this->rows));
            $this->line("Codes change in {$left}s. Each code works once per account.");

            return;
        }

        $this->table(['Area', 'Sign-in page', 'School code', 'Login', 'Password', 'Role', 'Code now', 'Authenticator key'], array_map(fn ($r) => [
            $r['area'], $r['url'], $r['school'], $r['login'], self::PASSWORD, $r['roles'],
            $r['secret'] === null ? '(not needed)' : $totp->currentCode($r['secret']), $r['secret'] ?? '—',
        ], $this->rows));
        $this->line('Password for every demo account: '.self::PASSWORD);
        $this->line("Codes change in {$left}s. Fresh codes: php artisan demo:accounts --codes (or add the key to an authenticator app).");
    }
}
