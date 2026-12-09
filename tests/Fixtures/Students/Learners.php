<?php

declare(strict_types=1);

namespace Tests\Fixtures\Students;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\LearnerIdentity\Matching\MatchResult;
use App\Modules\LearnerIdentity\Service\ReuseDecision;
use App\Modules\LearnerIdentity\Service\VerificationMethod;
use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\SchoolConfig\Settings\SchoolSettings;
use App\Modules\Students\Actions\Registration;
use App\Modules\Students\Actions\RegistrationInput;
use App\Modules\Students\Models\Student;
use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Models\Tenant;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;

/**
 * Prompt 16 test helpers. Everything goes through the real services, inside the given school. Names and numbers are
 * fictitious and Liberian-plausible (.claude/rules/50-testing.md); none is real personal data.
 */
final class Learners
{
    public const FEATURES = ['students', 'guardians', 'admissions', 'school_configuration', 'platform.learner_identity'];

    /** A provisioned school with the Prompt 16 features usable. */
    public static function school(string $label): Tenant
    {
        Features::catalog();
        $tenant = Identities::school($label);
        Features::enable($tenant, ...self::FEATURES);

        return $tenant;
    }

    /**
     * A provisioned school whose permanent code is exactly $code (registered through the real registry, so the county,
     * district and school sequences must lead to it: counties are added until the county code exists).
     */
    public static function schoolWithCode(string $code, string $label): Tenant
    {
        Features::catalog();
        $actor = RegistryActor::console('p16-fixture');
        $registry = app(RegistryService::class);
        $countyCode = substr($code, 0, 2);
        $county = County::query()->where('code', $countyCode)->first();
        while ($county === null) {
            $created = $registry->registerCounty($actor, 'P16 County '.bin2hex(random_bytes(3)))->record;
            if ($created->code === $countyCode) {
                $county = $created;
            } elseif ((int) $created->code > (int) $countyCode) {
                throw new \LogicException("County {$countyCode} cannot be reached in this database.");
            }
        }
        $district = District::query()->where('code', substr($code, 0, 5))->first();
        while ($district === null) {
            $created = $registry->registerDistrict($actor, $county->id, 'P16 District '.bin2hex(random_bytes(3)))->record;
            $district = $created->code === substr($code, 0, 5) ? $created : null;
            if ($district === null && $created->code > substr($code, 0, 5)) {
                throw new \LogicException("District {$code} cannot be reached in this database.");
            }
        }
        $school = null;
        while ($school === null) {
            $created = $registry->registerSchool($actor, $district->id, 'P16 School '.bin2hex(random_bytes(3)))->record;
            $school = $created->code === $code ? $created : null;
            if ($school === null && $created->code > $code) {
                throw new \LogicException("School {$code} cannot be reached in this database.");
            }
        }

        $tenant = app(RegisterTenant::class)('id-'.$label.'-'.substr(bin2hex(random_bytes(3)), 0, 5));
        app(TenantProvisioner::class)->provision($tenant);
        $tenant->forceFill(['school_code' => $code])->save();
        Features::enable($tenant, ...self::FEATURES);

        return $tenant->refresh();
    }

    public static function registrar(Tenant $tenant): SchoolUser
    {
        return Identities::schoolUser($tenant, [], ['registrar' => null]);
    }

    public static function admin(Tenant $tenant): SchoolUser
    {
        return Identities::schoolUser($tenant, [], ['school_administrator' => 100]);
    }

    public static function teacher(Tenant $tenant): SchoolUser
    {
        return Identities::schoolUser($tenant, [], ['teacher' => null]);
    }

    /** A platform account holding the Learner Identity Reviewer permissions (§16.1.1). */
    public static function reviewer(): CentralUser
    {
        Features::catalog();

        return Features::platformUser(['learner_identity.review', 'learner_identity.manage']);
    }

    /** @param array<string, mixed> $overrides */
    public static function input(array $overrides = []): RegistrationInput
    {
        return RegistrationInput::fromArray($overrides + [
            'first_name' => 'Comfort', 'middle_name' => 'Wleh', 'last_name' => 'Kollie', 'date_of_birth' => '2014-03-11', 'sex' => 'female',
            'admitted_on' => '2026-09-01',
            'guardians' => [['first_name' => 'Musu', 'last_name' => 'Kollie', 'relationship' => 'mother', 'phone' => '0777000111', 'primary' => '1']],
        ]);
    }

    /** check() then register() as a new learner, inside the school. */
    public static function register(Tenant $tenant, SchoolUser $actor, ?RegistrationInput $input = null): Student
    {
        $input ??= self::input();

        return Identities::in($tenant, function () use ($actor, $input) {
            $registration = app(Registration::class);
            $check = $registration->check($actor, $input);

            return $registration->register($actor, $input, $check->requestId, null);
        });
    }

    public static function check(Tenant $tenant, SchoolUser $actor, RegistrationInput $input): MatchResult
    {
        return Identities::in($tenant, fn () => app(Registration::class)->check($actor, $input));
    }

    /** Registers reusing the first candidate of $check, verified by $method. */
    public static function registerReusing(Tenant $tenant, SchoolUser $actor, RegistrationInput $input, MatchResult $check, VerificationMethod $method = VerificationMethod::TransferReference): Student
    {
        return Identities::in($tenant, fn () => app(Registration::class)->register($actor, $input, $check->requestId,
            new ReuseDecision($check->candidates[0]->reference, $method, 'Transfer letter TR-2026-114 checked with the previous school', true, $input->presentedLearnerId)));
    }

    public static function width(Tenant $tenant, int $width): void
    {
        Identities::in($tenant, fn () => app(SchoolSettings::class)->put(SchoolSettings::STUDENTS, ['student_id_width' => $width]));
    }
}
