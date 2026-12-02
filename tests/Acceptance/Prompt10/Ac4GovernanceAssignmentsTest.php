<?php

declare(strict_types=1);

use App\Modules\Authorization\Geo\GeoAssignmentSource;
use App\Modules\Authorization\Geo\GeoLevel;
use App\Modules\Authorization\Geo\GeoScope;
use App\Modules\Registry\Assignments\GovernanceAssignments;
use App\Modules\Registry\Assignments\RegistryGeoAssignments;
use App\Modules\Registry\Assignments\VacancyDetector;
use App\Modules\Registry\Codes\RegistryRefused;
use App\Modules\Registry\Governance\ScopedSchools;
use App\Modules\Registry\Models\GovernanceAssignment;
use App\Modules\Registry\Models\GovernanceAssignmentEvent;
use App\Modules\Registry\Models\GovernanceRole;
use App\Support\Audit\AuditEvent;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Registry\Registries;

// AC4 (§8.6.4, §16.4, GOV-01, AUZ-04, D-70): governance assignments carry dates, the assigning user and a reason;
// acting scope always has an end date and goes to the next-level officer; unfilled posts are flagged; and active
// assignments feed GeoScope on the server, taking effect immediately.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00', 'UTC'));
    $this->admin = Registries::admin();
    $this->actor = Registries::actor($this->admin);
    $this->service = app(GovernanceAssignments::class);
    $this->bong = Registries::counties($this->actor, 6);                                     // 06
    $this->d1 = Registries::district($this->actor, $this->bong, 'District One');             // 06001
    $this->d2 = Registries::district($this->actor, $this->bong, 'District Two');             // 06002
    $this->s1 = Registries::school($this->actor, $this->d1, 'School One', CarbonImmutable::parse('2026-01-01'));   // 06001001
    $this->s2 = Registries::school($this->actor, $this->d2, 'School Two', CarbonImmutable::parse('2026-01-01'));   // 06002001
    $this->today = CarbonImmutable::parse('2026-12-01');
});

test('AC4: the real assignment source is bound (Prompt 07 stub replaced)', function () {
    expect(app(GeoAssignmentSource::class))->toBeInstanceOf(RegistryGeoAssignments::class);
});

test('AC4: an assignment records dates, the assigning user and a reason, with history and audit', function () {
    $deo = Registries::governanceUser('DEO');
    $a = $this->service->assign($this->actor, $deo, GovernanceRole::Deo, $this->d1->id, $this->today, null, false, 'Appointed by letter 12');

    expect($a->effective_from->toDateString())->toBe('2026-12-01')->and($a->effective_to)->toBeNull()
        ->and($a->assigned_by)->toBe($this->admin->id)->and($a->reason)->toBe('Appointed by letter 12')
        ->and($a->level)->toBe(GeoLevel::District)
        ->and(GovernanceAssignmentEvent::query()->where('governance_assignment_id', $a->id)->sole()->event)->toBe('assigned')
        ->and(AuditEvent::query()->where('action', 'governance.assignment_created')->sole()->after)->toMatchArray(['role' => 'deo', 'district' => '06001']);
});

test('AC4: active assignments feed GeoScope; scope is enforced on the server for each level', function () {
    $principal = Registries::governanceUser('Principal');
    $deo = Registries::governanceUser('DEO');
    $ceo = Registries::governanceUser('County officer');
    $ministry = Registries::governanceUser('Ministry');
    $this->service->assign($this->actor, $principal, GovernanceRole::Principal, $this->s1->id, $this->today, null, false, 'Appointed');
    $this->service->assign($this->actor, $deo, GovernanceRole::Deo, $this->d2->id, $this->today, null, false, 'Appointed');
    $this->service->assign($this->actor, $ceo, GovernanceRole::CountyOfficer, $this->bong->id, $this->today, null, false, 'Appointed');
    $this->service->assign($this->actor, $ministry, GovernanceRole::Ministry, null, $this->today, null, false, 'Appointed', 'MoE authorization 2026/001');

    $codes = fn ($user) => (new ScopedSchools($user, $this->today))->schools()->pluck('code')->all();

    expect(GeoScope::for($principal)->refs(GeoLevel::School))->toBe(['06001001'])
        ->and($codes($principal))->toBe(['06001001'])
        ->and($codes($deo))->toBe(['06002001'])
        ->and($codes($ceo))->toBe(['06001001', '06002001'])
        ->and(GeoScope::for($ministry)->isNational())->toBeTrue()
        ->and($codes(Registries::governanceUser('Unassigned')))->toBe([]);
});

test('AC4 §16.4: scope changes take effect immediately on reassignment', function () {
    $deo = Registries::governanceUser('DEO');
    $successor = Registries::governanceUser('Successor');
    $a = $this->service->assign($this->actor, $deo, GovernanceRole::Deo, $this->d1->id, CarbonImmutable::parse('2026-06-01'), null, false, 'Appointed');
    expect(GeoScope::for($deo)->refs(GeoLevel::District))->toBe(['06001']);

    $this->service->reassign($this->actor, $a, $successor, $this->today, 'Officer transferred');

    expect(GeoScope::for($deo)->isEmpty())->toBeTrue()
        ->and(GeoScope::for($deo, CarbonImmutable::parse('2026-11-30'))->refs(GeoLevel::District))->toBe(['06001']) // history kept
        ->and(GeoScope::for($successor)->refs(GeoLevel::District))->toBe(['06001'])
        ->and($a->fresh()->effective_to->toDateString())->toBe('2026-11-30')
        ->and($a->fresh()->end_reason)->toBe('Officer transferred')
        ->and(GovernanceAssignmentEvent::query()->where('governance_assignment_id', $a->id)->pluck('event')->all())->toBe(['assigned', 'ended', 'reassigned']); // reassigned names the successor (C10-6)

    $this->service->end($this->actor, GovernanceAssignment::query()->where('central_user_id', $successor->id)->sole(), $this->today, 'Left office');
    $this->travelTo(CarbonImmutable::parse('2026-12-02 08:00', 'UTC'));
    expect(GeoScope::for($successor)->isEmpty())->toBeTrue();
});

test('AC4 §8.6.4: acting scope requires an end date (service, value object and database)', function () {
    $ceo = Registries::governanceUser('County officer');
    $this->service->assign($this->actor, $ceo, GovernanceRole::CountyOfficer, $this->bong->id, $this->today, null, false, 'Appointed');

    expect(fn () => $this->service->assign($this->actor, $ceo, GovernanceRole::Deo, $this->d1->id, $this->today, null, true, 'Acting'))
        ->toThrow(RegistryRefused::class, 'Acting scope needs an end date');

    $acting = $this->service->assign($this->actor, $ceo, GovernanceRole::Deo, $this->d1->id, $this->today, $this->today->addDays(60), true, 'Acting while vacant');
    expect($acting->is_acting)->toBeTrue()
        ->and(GeoScope::for($ceo)->label())->toContain('acting until 2027-01-30');

    expect(fn () => DB::connection('central')->table('governance_assignments')->where('id', $acting->id)->update(['effective_to' => null]))
        ->toThrow(QueryException::class);
});

test('AC4 §8.6.4: only the next-level officer can be given acting scope', function () {
    $stranger = Registries::governanceUser('Other county officer');
    $deoD2 = Registries::governanceUser('DEO of District Two');
    $this->service->assign($this->actor, $deoD2, GovernanceRole::Deo, $this->d2->id, $this->today, null, false, 'Appointed');

    expect(fn () => $this->service->assign($this->actor, $stranger, GovernanceRole::Deo, $this->d1->id, $this->today, $this->today->addDays(30), true, 'Acting'))
        ->toThrow(RegistryRefused::class, 'next-level officer')
        // DEO of district 2 is not the DEO of school 1's district.
        ->and(fn () => $this->service->assign($this->actor, $deoD2, GovernanceRole::Principal, $this->s1->id, $this->today, $this->today->addDays(30), true, 'Acting'))
        ->toThrow(RegistryRefused::class, 'next-level officer');

    $acting = $this->service->assign($this->actor, $deoD2, GovernanceRole::Principal, $this->s2->id, $this->today, $this->today->addDays(30), true, 'Acting Principal');
    expect($acting->is_acting)->toBeTrue();
});

test('AC4 D-70: a Ministry-level assignment needs the written authorization reference', function () {
    $ministry = Registries::governanceUser('Ministry');

    expect(fn () => $this->service->assign($this->actor, $ministry, GovernanceRole::Ministry, null, $this->today, null, false, 'Appointed'))
        ->toThrow(RegistryRefused::class, 'written authorization reference');
    expect(fn () => DB::connection('central')->table('governance_assignments')->insert(['id' => (string) str()->ulid(), 'central_user_id' => $ministry->id, 'role' => 'ministry', 'level' => 'national',
        'effective_from' => '2026-12-01', 'reason' => 'x', 'created_at' => now(), 'updated_at' => now()]))->toThrow(QueryException::class);
});

test('AC4: only governance accounts hold assignments; only platform administrators with governance.users_manage assign', function () {
    $deo = Registries::governanceUser('DEO');

    expect(fn () => $this->service->assign($this->actor, Identities::central('platform'), GovernanceRole::Deo, $this->d1->id, $this->today, null, false, 'x x x'))
        ->toThrow(RegistryRefused::class, 'Only governance accounts')
        ->and(fn () => $this->service->assign(Registries::actor(Registries::admin(['registry.manage'])), $deo, GovernanceRole::Deo, $this->d1->id, $this->today, null, false, 'x x x'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $this->service->assign(Registries::actor($deo), $deo, GovernanceRole::Deo, $this->d1->id, $this->today, null, false, 'x x x'))
        ->toThrow(AuthorizationException::class);
});

test('AC4: assignments are never edited or deleted; overlapping duplicates are refused', function () {
    $deo = Registries::governanceUser('DEO');
    $a = $this->service->assign($this->actor, $deo, GovernanceRole::Deo, $this->d1->id, $this->today, null, false, 'Appointed');

    expect(fn () => $this->service->assign($this->actor, $deo, GovernanceRole::Deo, $this->d1->id, $this->today->addDays(5), null, false, 'Again'))
        ->toThrow(RegistryRefused::class, 'overlapping');
    $a->district_id = $this->d2->id;
    expect(fn () => $a->save())->toThrow(LogicException::class)
        ->and(fn () => $a->fresh()->delete())->toThrow(LogicException::class);
});

test('AC4: districts without an active DEO and counties without a County Education Officer are flagged', function () {
    $deo = Registries::governanceUser('DEO');
    $ceo = Registries::governanceUser('County officer');
    $this->service->assign($this->actor, $deo, GovernanceRole::Deo, $this->d1->id, $this->today, null, false, 'Appointed');

    // Counties 01–05 are fillers created only to reach code 06; they are vacant too, so only county 06 is checked here.
    $flags = fn () => collect(app(VacancyDetector::class)->vacancies())->filter(fn ($v) => str_starts_with($v['code'], '06'))->values()->map(fn ($v) => $v['level'].':'.$v['code'].':'.($v['acting_until'] ?? '-'))->all();
    expect($flags())->toBe(['district:06002:-', 'county:06:-']);

    $this->service->assign($this->actor, $ceo, GovernanceRole::CountyOfficer, $this->bong->id, $this->today, null, false, 'Appointed');
    $this->service->assign($this->actor, $ceo, GovernanceRole::Deo, $this->d2->id, $this->today, $this->today->addDays(30), true, 'Acting cover');
    expect($flags())->toBe(['district:06002:2026-12-31']);

    $this->artisan('registries:flag-vacancies')->assertSuccessful()->expectsOutputToContain('06002');
    expect(AuditEvent::query()->where('action', 'governance.vacancies_flagged')->sole()->after['posts'])->toContain('district 06002')->not->toContain('county 06');
});
