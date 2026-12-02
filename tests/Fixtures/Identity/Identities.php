<?php

declare(strict_types=1);

namespace Tests\Fixtures\Identity;

use App\Modules\Authorization\Catalog\CatalogSync;
use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\Authorization\Models\Permission;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Livewire\Login;
use App\Modules\Identity\Livewire\MfaChallenge;
use App\Modules\Identity\Livewire\MfaEnrol;
use App\Modules\Identity\Mfa\Totp;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Prompt 06 test fixtures: real provisioned schools with a school code, real central and school identities with
 * roles, and helpers that drive the real Livewire sign-in, enrolment and challenge components.
 */
final class Identities
{
    public const PASSWORD = 'correct-horse-battery';

    /** D-61 categories (§18.5, §33.6) → how to create an identity of that category. */
    public const D61_CATEGORIES = [
        'platform staff' => ['central', 'platform', null],
        'governance officer' => ['central', 'governance', null],
        'school administrator' => ['school', 'school_administrator', null],
        'principal' => ['school', 'principal', null],
        'vice principal (academics)' => ['school', 'vice_principal_academics', null],
        'finance user (bursar)' => ['school', 'bursar', null],
        'finance user (finance staff)' => ['school', 'finance_staff', null],
        'payroll user' => ['school', 'payroll_officer', null],
        'HR user' => ['school', 'hr_officer', null],
    ];

    public static function school(string $label): Tenant
    {
        $key = 'id-'.$label.'-'.substr(bin2hex(random_bytes(3)), 0, 5);
        $tenant = app(RegisterTenant::class)($key);
        app(TenantProvisioner::class)->provision($tenant);
        // Prompt 12 (P10-F1): tenants.school_code is a foreign key to the school registry, so the fixture registers a real
        // registry school (generated 8-digit code) in a shared fixture district.
        $tenant->forceFill(['school_code' => self::registrySchoolCode($label)])->save();

        return $tenant->refresh();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    /** Registers a school in the fixture district (created on first use) and returns its permanent code. */
    public static function registrySchoolCode(string $label): string
    {
        $actor = RegistryActor::console('test-fixture');
        $registry = app(RegistryService::class);
        $district = District::query()->where('name', 'Fixture District')->first();
        if ($district === null) {
            $county = County::query()->where('name', 'Fixture County')->first() ?? $registry->registerCounty($actor, 'Fixture County')->record;
            $district = $registry->registerDistrict($actor, $county->id, 'Fixture District')->record;
        }

        return $registry->registerSchool($actor, $district->id, 'Fixture '.$label.' '.Str::lower(Str::random(6)))->record->code;
    }

    public static function in(Tenant $tenant, Closure $work): mixed
    {
        return app(TenantDatabaseResolver::class)->run($tenant, ResolutionPurpose::SubscriptionOnly, $work);
    }

    /**
     * Roles are the school's baseline templates when the key is one (seeded at provisioning since Prompt 07), otherwise
     * a new role. The role gets the given admin level, as when Prompt 06 created it; a non-null level makes it an
     * identity administrator, so since Prompt 07 the identity.administer permission is attached too (N7-2).
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, int|null>  $roles  role key => admin_level
     */
    public static function schoolUser(Tenant $tenant, array $attributes = [], array $roles = []): SchoolUser
    {
        return self::in($tenant, function () use ($attributes, $roles) {
            $user = SchoolUser::factory()->create($attributes);

            foreach ($roles as $key => $level) {
                // requires_mfa is explicitly false: the D-61 lock must still force it on (§22.1).
                $role = Role::query()->firstOrCreate(['key' => $key], ['name' => Str::headline($key), 'requires_mfa' => false, 'admin_level' => $level]);

                // The requested level always wins (as when Prompt 06 created the role), also over a template's level.
                $role->forceFill(['admin_level' => $level])->save();

                if ($level !== null) {
                    $role->permissions()->syncWithoutDetaching([Permission::query()->where('key', 'identity.administer')->value('id')]);
                }

                $user->roles()->attach($role->id);
            }

            return $user;
        });
    }

    /** The platform and governance catalogs and templates (Prompt 07); idempotent, cheap when already present. */
    public static function centralCatalog(): void
    {
        if (CentralPermission::query()->doesntExist()) {
            app(CatalogSync::class)->syncCentral();
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function central(string $domain = 'platform', ?int $adminLevel = null, array $attributes = []): CentralUser
    {
        $user = CentralUser::factory()->create(['domain' => $domain, ...$attributes]);

        if ($adminLevel !== null) {
            // Prompt 06's "administrator of the domain" (N7-2): the level plus, since Prompt 07, the domain's
            // administration permissions (platform: also device control and governance links, as in Prompt 06).
            self::centralCatalog();
            $role = CentralRole::query()->create(['key' => $domain.'_admin_'.Str::lower(Str::random(6)), 'domain' => $domain, 'name' => 'Administrator', 'admin_level' => $adminLevel]);
            $keys = $domain === 'platform' ? ['identity.administer', 'devices.control', 'governance.links_manage'] : ['identity.administer'];
            $role->permissions()->attach(CentralPermission::query()->where('domain', $domain)->whereIn('key', $keys)->pluck('id')->all());
            $user->roles()->attach($role->id);
        }

        return $user;
    }

    /** Creates an identity of one D-61 category; school identities are created in $tenant. */
    public static function ofCategory(string $category, Tenant $tenant): Identity
    {
        [$kind, $which] = self::D61_CATEGORIES[$category];

        return $kind === 'central' ? self::central($which) : self::schoolUser($tenant, [], [$which => null]);
    }

    public static function installationId(): string
    {
        return (string) Str::uuid();
    }

    /** Signs in through the real Livewire sign-in page. */
    public static function login(Identity $user, ?Tenant $tenant = null, string $password = self::PASSWORD, ?string $installationId = null, ?string $identifier = null): Testable
    {
        $side = $user->authGuard()->isCentral() ? $user->authGuard() : AuthGuard::School;
        $identifier ??= $side->isCentral() ? (string) $user->emailAddress() : (string) $user->getAttribute('username');

        return self::attempt($side, $identifier, $password, $tenant?->school_code, $installationId ?? self::installationId());
    }

    public static function attempt(AuthGuard $side, string $identifier, string $password, ?string $schoolCode = null, ?string $installationId = null): Testable
    {
        Auth::forgetGuards();

        return Livewire::withHeaders(['User-Agent' => 'Mozilla/5.0 (Linux; Android 14; SM-A145F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Mobile Safari/537.36'])
            ->test(Login::class, ['side' => $side->value])
            ->set('schoolCode', (string) $schoolCode)
            ->set('identifier', $identifier)
            ->set('password', $password)
            ->set('installationId', $installationId ?? self::installationId())
            ->set('deviceMode', 'browser')
            ->set('appVersion', '2.0.0-test')
            ->call('login');
    }

    /** Enrols TOTP through the real enrolment component; returns the recovery codes shown once. */
    public static function enrolTotp(Identity $user, ?Tenant $tenant = null): array
    {
        $run = function () use ($user) {
            $component = Livewire::test(MfaEnrol::class, ['guard' => $user->authGuard()->value]);
            $component->set('code', self::codeFor($user))->call('confirm')->assertHasNoErrors();

            return $component->get('recoveryCodes');
        };

        return $tenant === null ? $run() : self::in($tenant, $run);
    }

    public static function challenge(Identity $user, ?Tenant $tenant = null, ?string $code = null, bool $recovery = false): Testable
    {
        $run = fn () => Livewire::test(MfaChallenge::class, ['guard' => $user->authGuard()->value])
            ->set('useRecovery', $recovery)
            ->set('code', $code ?? self::codeFor($user))
            ->call('verify');

        return $tenant === null ? $run() : self::in($tenant, $run);
    }

    /** The TOTP code of the current step, read from the user's (encrypted) factor. Moves past a used step first. */
    public static function codeFor(Identity $user): string
    {
        $read = fn () => $user->mfaFactors()->where('type', 'totp')->first();
        $factor = $user->schoolTenantId() === null ? $read() : self::in(Tenant::query()->findOrFail($user->schoolTenantId()), $read);
        $used = $factor->getAttribute('last_used_timestep');

        if ($used !== null && $used >= Totp::step() - 1) {
            test()->travel(($used - Totp::step() + 2) * 30)->seconds();
        }

        return app(Totp::class)->currentCode((string) $factor->getAttribute('totp_secret'));
    }

    /**
     * Signs in completely: password, then enrolment (first time) or challenge. Returns the recovery codes when it
     * enrolled.
     *
     * @return list<string>
     */
    public static function signedIn(Identity $user, ?Tenant $tenant = null, ?string $installationId = null): array
    {
        $school = $user->authGuard()->isCentral() ? null : $tenant;
        $result = self::login($user, $tenant, installationId: $installationId);
        $result->assertHasNoErrors();
        $enrolled = $school === null ? $user->mfaFactors()->whereNotNull('confirmed_at')->exists()
            : self::in($school, fn () => $user->mfaFactors()->whereNotNull('confirmed_at')->exists());

        if ($enrolled) {
            self::challenge($user, $school)->assertHasNoErrors();

            return [];
        }

        return self::enrolTotp($user, $school);
    }

    /**
     * Prompt 07 permission matrix: signs in through the real password step, then marks the second factor as passed and
     * the identity as recently confirmed. MFA itself is proven by the Prompt 06 acceptance suite; the matrix tests
     * what a fully signed-in identity of each role may reach.
     */
    public static function fullySignedIn(Identity $user, ?Tenant $tenant = null): void
    {
        self::login($user, $tenant)->assertHasNoErrors();
        AuthSession::for(app('session')->driver())->markMfaVerified($user->authGuard());
        self::fresh();
    }

    /** Forgets cached guards so the next request loads the user again through its provider. */
    public static function fresh(): void
    {
        Auth::forgetGuards();
    }
}
