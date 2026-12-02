<?php

declare(strict_types=1);

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Geo\GeoLevel;
use App\Modules\Authorization\Geo\GeoScope;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryAuthority;
use App\Modules\Registry\Assignments\GovernanceAssignments;
use App\Modules\Registry\Assignments\VacancyDetector;
use App\Modules\Registry\Codes\RegistryRefused;
use App\Modules\Registry\Governance\ScopedSchools;
use App\Modules\Registry\Livewire\CountiesPage;
use App\Modules\Registry\Livewire\GovernanceAssignmentsPage;
use App\Modules\Registry\Livewire\RegistryHistoryPage;
use App\Modules\Registry\Livewire\SchoolsPage;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\GovernanceAssignment;
use App\Modules\Registry\Models\GovernanceAssignmentEvent;
use App\Modules\Registry\Models\GovernanceRole;
use App\Modules\Registry\Models\RegistryStatus;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Registry\Registries;

// Prompt 10 review findings (docs/reviews/prompt-10-code-review.md C10-*, prompt-10-security-review.md S10-*).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00', 'UTC'));
    $this->admin = Registries::admin();
    $this->actor = Registries::actor($this->admin);
    $this->service = app(GovernanceAssignments::class);
    $this->today = CarbonImmutable::parse('2026-12-01');
    $this->county = Registries::county($this->actor, 'Alpha');                     // 01
    $this->d1 = Registries::district($this->actor, $this->county, 'One');          // 01001
    $this->d2 = Registries::district($this->actor, $this->county, 'Two');          // 01002
    $this->school = Registries::school($this->actor, $this->d1, 'School', CarbonImmutable::parse('2026-01-01'));
});

test('C10-1/S10-1: the covering assignment must last the whole acting period', function () {
    $deo = Registries::governanceUser('DEO');
    $this->service->assign($this->actor, $deo, GovernanceRole::Deo, $this->d1->id, $this->today, CarbonImmutable::parse('2027-01-31'), false, 'Appointed');

    expect(fn () => $this->service->assign($this->actor, $deo, GovernanceRole::Principal, $this->school->id, $this->today, CarbonImmutable::parse('2027-03-01'), true, 'Acting'))
        ->toThrow(RegistryRefused::class, 'next-level officer');
    expect($this->service->assign($this->actor, $deo, GovernanceRole::Principal, $this->school->id, $this->today, CarbonImmutable::parse('2027-01-31'), true, 'Acting')->is_acting)->toBeTrue();
});

test('C10-1/S10-1: ending the covering assignment ends the acting scope that depended on it', function () {
    $ceo = Registries::governanceUser('County officer');
    $covering = $this->service->assign($this->actor, $ceo, GovernanceRole::CountyOfficer, $this->county->id, $this->today, null, false, 'Appointed');
    $acting = $this->service->assign($this->actor, $ceo, GovernanceRole::Deo, $this->d2->id, $this->today, $this->today->addDays(60), true, 'Acting cover');

    $this->service->end($this->actor, $covering, $this->today->addDays(9), 'Left office');

    expect($acting->fresh()->effective_to->toDateString())->toBe('2026-12-10')
        ->and($acting->fresh()->end_reason)->toContain('covering County Education Officer assignment ended')
        ->and(GeoScope::for($ceo, $this->today->addDays(10))->isEmpty())->toBeTrue();
});

test('C10-1/S10-1: redistricting a school ends its acting Principal scope; acting across a scheduled move is refused', function () {
    $deo = Registries::governanceUser('DEO');
    $this->service->assign($this->actor, $deo, GovernanceRole::Deo, $this->d1->id, $this->today, null, false, 'Appointed');
    $acting = $this->service->assign($this->actor, $deo, GovernanceRole::Principal, $this->school->id, $this->today, $this->today->addDays(60), true, 'Acting Principal');

    Registries::service()->reassign($this->actor, $this->school, $this->d2->id, $this->today->addDays(20), 'Boundary change', null);

    expect($acting->fresh()->effective_to->toDateString())->toBe('2026-12-20')
        ->and(GeoScope::for($deo, $this->today->addDays(25))->refs(GeoLevel::School))->toBe([]);

    $other = Registries::school($this->actor, $this->d1, 'Other', CarbonImmutable::parse('2026-01-01'));
    Registries::service()->reassign($this->actor, $other, $this->d2->id, $this->today->addDays(30), 'Boundary change', null);
    expect(fn () => $this->service->assign($this->actor, $deo, GovernanceRole::Principal, $other->id, $this->today, $this->today->addDays(40), true, 'Acting'))
        ->toThrow(RegistryRefused::class, 'changes district during the acting period');
});

test('S10-4: an ended assignment cannot be ended again or changed', function () {
    $deo = Registries::governanceUser('DEO');
    $a = $this->service->assign($this->actor, $deo, GovernanceRole::Deo, $this->d1->id, $this->today->subDays(30), null, false, 'Appointed');
    $this->service->end($this->actor, $a, $this->today->subDays(10), 'Left');

    expect(fn () => $this->service->end($this->actor, $a->fresh(), $this->today->subDays(20), 'Rewrite'))->toThrow(RegistryRefused::class, 'already ended');
    $row = $a->fresh();
    $row->end_reason = 'changed';
    expect(fn () => $row->save())->toThrow(LogicException::class);
});

test('an assignment cancelled before it starts never grants scope', function () {
    $deo = Registries::governanceUser('DEO');
    $a = $this->service->assign($this->actor, $deo, GovernanceRole::Deo, $this->d1->id, $this->today->addDays(10), null, false, 'Appointed');

    $this->service->end($this->actor, $a, $this->today->addDays(9), 'Appointment withdrawn');

    expect(GeoScope::for($deo, $this->today->addDays(10))->isEmpty())->toBeTrue()
        ->and($a->fresh()->end_reason)->toContain('cancelled before it took effect')
        ->and($this->service->assign($this->actor, $deo, GovernanceRole::Deo, $this->d1->id, $this->today->addDays(10), null, false, 'Re-appointed'))->toBeInstanceOf(GovernanceAssignment::class);
});

test('C10-6: a reassignment links the old assignment to its successor', function () {
    $deo = Registries::governanceUser('DEO');
    $old = $this->service->assign($this->actor, $deo, GovernanceRole::Deo, $this->d1->id, $this->today->subDays(30), null, false, 'Appointed');
    $new = $this->service->reassign($this->actor, $old, Registries::governanceUser('Successor'), $this->today, 'Transferred');

    $event = GovernanceAssignmentEvent::query()->where('governance_assignment_id', $old->id)->where('event', 'reassigned')->sole();
    expect($event->snapshot['successor_assignment'])->toBe($new->id);
});

test('D-70 / S10-10: the Ministry authorization reference needs at least 3 characters', function () {
    expect(fn () => $this->service->assign($this->actor, Registries::governanceUser('M'), GovernanceRole::Ministry, null, $this->today, null, false, 'Appointed', 'x'))
        ->toThrow(RegistryRefused::class, 'at least 3 characters');
});

test('C10-2/S10-2: a console actor is refused outside the allow-listed command and the testing environment', function () {
    app()->detectEnvironment(fn () => 'production');

    try {
        expect(RegistryAuthority::consoleActorAllowed('registries:import-counties'))->toBeFalse() // not the running command
            ->and(RegistryAuthority::consoleActorAllowed('queue:work'))->toBeFalse()
            ->and(fn () => Registries::service()->registerCounty(RegistryActor::console('tinker'), 'Refused'))->toThrow(LogicException::class, 'allow-listed');
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
    expect(County::query()->where('name', 'Refused')->exists())->toBeFalse();
});

test('S10-3: governance-assignment events are hidden from registry-only administrators', function () {
    $this->service->assign($this->actor, Registries::governanceUser('DEO'), GovernanceRole::Deo, $this->d1->id, $this->today, null, false, 'Secret reason text');

    $this->actingAs($this->admin, 'platform');
    Livewire::test(RegistryHistoryPage::class)->assertSee('Secret reason text');

    $this->actingAs(Registries::admin(['registry.manage']), 'platform');
    Livewire::test(RegistryHistoryPage::class)->assertSee('county registered')->assertDontSee('Secret reason text')
        ->set('kind', 'assignment')->assertDontSee('Secret reason text');
});

test('C10-3/S10-11: a permission revoked after the page opened refuses the next action (hydrate) and writes nothing', function () {
    $this->actingAs($this->admin, 'platform');
    $page = Livewire::test(CountiesPage::class)->assertOk();
    $assignments = Livewire::test(GovernanceAssignmentsPage::class)->assertOk();

    $this->admin->roles()->detach();
    app(Permissions::class)->flush();

    // The next request (here the property update) is refused at hydrate, before any action can run.
    $page->set('name', 'Too late')->assertForbidden();
    $assignments->call('assign')->assertForbidden();
    expect(County::query()->where('name', 'Too late')->exists())->toBeFalse();
});

test('C10-3/S10-11: when the feature is not released the screens and the services refuse', function () {
    $this->actingAs($this->admin, 'platform');
    Features::release(ReleaseStatus::InDevelopment, 'platform.geography');

    Livewire::test(CountiesPage::class)->assertForbidden(); // the permission check includes the feature state
    expect(fn () => Registries::service()->registerCounty($this->actor, 'Refused'))->toThrow(AuthorizationException::class);
});

test('S10-11 / C10-8: a suspended governance user sees no schools and leaves the post vacant', function () {
    $deo = Registries::governanceUser('DEO');
    $this->service->assign($this->actor, $deo, GovernanceRole::Deo, $this->d1->id, $this->today, null, false, 'Appointed');
    expect((new ScopedSchools($deo, $this->today))->schools()->pluck('code')->all())->toBe([$this->school->code]);

    $deo->forceFill(['status' => 'suspended'])->save();

    expect((new ScopedSchools($deo->fresh(), $this->today))->schools()->all())->toBe([])
        ->and(collect(app(VacancyDetector::class)->vacancies())->pluck('code')->all())->toContain('01001');
});

test('C10-9: deactivating a district that still has schools or officers warns the administrator', function () {
    $this->service->assign($this->actor, Registries::governanceUser('DEO'), GovernanceRole::Deo, $this->d1->id, $this->today, null, false, 'Appointed');

    $warnings = Registries::service()->setStatus($this->actor, $this->d1, RegistryStatus::Inactive, 'Merged');

    expect($warnings)->toHaveCount(2)->and($warnings[0])->toContain('1 school(s) are still assigned')->and($warnings[1])->toContain('still in effect');
});

test('S10-8: filters accept only well-formed codes; LIKE wildcards in a search are literal', function () {
    $this->actingAs($this->admin, 'platform');

    Livewire::test(SchoolsPage::class)->set('county', "01' OR 1=1")->assertSee('01001001')
        ->set('county', '')->set('search', '%')->assertDontSee('01001001')
        ->set('search', '0100100')->assertSee('01001001');
});
