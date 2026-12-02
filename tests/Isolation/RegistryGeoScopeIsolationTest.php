<?php

declare(strict_types=1);

use App\Modules\Registry\Assignments\GovernanceAssignments;
use App\Modules\Registry\Governance\ScopedSchools;
use App\Modules\Registry\Models\GovernanceRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Registry\Registries;

// Prompt 10 §11: the geo-scope filter tests of Prompt 07 extended with real registry data (§16.4, AUZ-04). Governance
// officers of area A never receive rows of area B; a school user can never reach the central registry; and the
// registry lives only in the central database (no school database holds it).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actor = Registries::actor();
    $this->assign = app(GovernanceAssignments::class);
    $this->day = CarbonImmutable::now('UTC')->startOfDay();
    $this->countyA = Registries::county($this->actor, 'County A');
    $this->countyB = Registries::county($this->actor, 'County B');
    $this->districtA = Registries::district($this->actor, $this->countyA, 'District A');
    $this->districtB = Registries::district($this->actor, $this->countyB, 'District B');
    $this->schoolA = Registries::school($this->actor, $this->districtA, 'School A');
    $this->schoolB = Registries::school($this->actor, $this->districtB, 'School B');
});

function p10Codes($user, CarbonImmutable $day): array
{
    return (new ScopedSchools($user, $day))->schools()->pluck('code')->all();
}

test('A vs B: Principals, DEOs and County Education Officers of A never see B (and the reverse)', function (GovernanceRole $role) {
    $targets = match ($role) {
        GovernanceRole::Principal => [$this->schoolA->id, $this->schoolB->id],
        GovernanceRole::Deo => [$this->districtA->id, $this->districtB->id],
        default => [$this->countyA->id, $this->countyB->id],
    };
    $officerA = Registries::governanceUser('Officer A');
    $officerB = Registries::governanceUser('Officer B');
    $this->assign->assign($this->actor, $officerA, $role, $targets[0], $this->day, null, false, 'Appointed');
    $this->assign->assign($this->actor, $officerB, $role, $targets[1], $this->day, null, false, 'Appointed');

    expect(p10Codes($officerA, $this->day))->toBe([$this->schoolA->code])
        ->and(p10Codes($officerB, $this->day))->toBe([$this->schoolB->code]);
})->with([GovernanceRole::Principal, GovernanceRole::Deo, GovernanceRole::CountyOfficer]);

test('an officer without an active assignment, or with an ended one, sees nothing', function () {
    $officer = Registries::governanceUser('Former DEO');
    $a = $this->assign->assign($this->actor, $officer, GovernanceRole::Deo, $this->districtA->id, $this->day->subDays(30), null, false, 'Appointed');
    $this->assign->end($this->actor, $a, $this->day->subDay(), 'Left office');

    expect(p10Codes($officer, $this->day))->toBe([])
        ->and(p10Codes(Registries::governanceUser('Nobody'), $this->day))->toBe([]);
});

test('a school user cannot reach any registry or assignment route', function () {
    $school = Identities::school('p10iso');
    $user = Identities::schoolUser($school);
    Identities::fullySignedIn($user, $school);

    foreach (['platform.registry.counties', 'platform.registry.schools', 'platform.registry.history', 'platform.governance.assignments'] as $route) {
        $this->get(route($route))->assertForbidden();
    }
});

test('the registry tables exist only in the central database', function () {
    $school = Identities::school('p10db');

    Identities::in($school, function () {
        foreach (['counties', 'districts', 'schools', 'code_counters', 'school_district_assignments', 'governance_assignments'] as $table) {
            expect(Schema::connection('tenant')->hasTable($table))->toBeFalse();
        }
    });
});
