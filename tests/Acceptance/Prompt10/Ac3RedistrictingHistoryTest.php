<?php

declare(strict_types=1);

use App\Modules\Registry\Actions\CurrentDistrict;
use App\Modules\Registry\Assignments\GovernanceAssignments;
use App\Modules\Registry\Codes\RegistryRefused;
use App\Modules\Registry\Codes\StudentIdPrefix;
use App\Modules\Registry\Governance\ScopedSchools;
use App\Modules\Registry\Models\GovernanceRole;
use App\Modules\Registry\Models\RegistryStatus;
use App\Modules\Registry\Models\SchoolDistrictAssignment;
use App\Support\Audit\AuditEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Registry\Registries;

// AC3 (D-39, §8.5, GEO-03): a school keeps its permanent code when its administrative district changes; the current
// district is a dated assignment with full history (from, to, changed by, reason, supporting reference); scope and
// reports use the assignment as of their date; renames change only the name; merges and splits create new districts
// and reassign schools by dated assignment.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = Registries::admin();
    $this->actor = Registries::actor($this->admin);
    $this->county = Registries::counties($this->actor, 6);       // 06
    $this->old = Registries::district($this->actor, $this->county, 'District One');   // 06001
    $this->new = Registries::district($this->actor, $this->county, 'District Two');   // 06002
    $this->school = Registries::school($this->actor, $this->old, 'Example School', CarbonImmutable::parse('2026-01-05'));
});

test('AC3: registration creates the first dated assignment in the registration district', function () {
    $history = $this->school->districtAssignments()->get();

    expect($history)->toHaveCount(1)
        ->and($history[0]->district_id)->toBe($this->old->id)
        ->and($history[0]->effective_from->toDateString())->toBe('2026-01-05')
        ->and($history[0]->effective_to)->toBeNull()
        ->and($history[0]->changed_by)->toBe($this->admin->id);
});

test('AC3 D-39: redistricting keeps the code and Student ID prefix; a report dated before the change resolves the old district', function () {
    Registries::service()->reassign($this->actor, $this->school, $this->new->id, CarbonImmutable::parse('2026-09-01'), 'District boundary change', 'Letter ALT-2026-17');

    $resolver = app(CurrentDistrict::class);
    $school = $this->school->fresh();

    expect($school->code)->toBe('06001001')
        ->and($school->registration_district_id)->toBe($this->old->id)
        ->and(StudentIdPrefix::fromSchoolCode($school->code))->toBe('06-01-0001')
        ->and($resolver->currentDistrictOn($school, CarbonImmutable::parse('2026-08-31'))->code)->toBe('06001')
        ->and($resolver->currentDistrictOn($school, CarbonImmutable::parse('2026-09-01'))->code)->toBe('06002')
        ->and($resolver->currentDistrictOn($school, CarbonImmutable::parse('2027-03-01'))->code)->toBe('06002')
        ->and($resolver->currentDistrictOn($school, CarbonImmutable::parse('2025-12-31')))->toBeNull();

    $history = $school->districtAssignments()->get();
    expect($history)->toHaveCount(2)
        ->and($history[0]->effective_to->toDateString())->toBe('2026-08-31')
        ->and($history[1]->effective_from->toDateString())->toBe('2026-09-01')
        ->and($history[1]->reason)->toBe('District boundary change')
        ->and($history[1]->supporting_reference)->toBe('Letter ALT-2026-17')
        ->and($history[1]->changed_by)->toBe($this->admin->id)
        ->and(AuditEvent::query()->where('action', 'registry.school_reassigned')->sole()->after)->toMatchArray(['district' => '06002', 'code' => '06001001']);
});

test('AC3 D-39: governance scope follows the assignment as of the date, not the code prefix', function () {
    $deoOld = Registries::governanceUser('DEO One');
    $deoNew = Registries::governanceUser('DEO Two');
    $assignments = app(GovernanceAssignments::class);
    $assignments->assign($this->actor, $deoOld, GovernanceRole::Deo, $this->old->id, CarbonImmutable::parse('2026-01-01'), null, false, 'Appointed');
    $assignments->assign($this->actor, $deoNew, GovernanceRole::Deo, $this->new->id, CarbonImmutable::parse('2026-01-01'), null, false, 'Appointed');
    Registries::service()->reassign($this->actor, $this->school, $this->new->id, CarbonImmutable::parse('2026-09-01'), 'Boundary change', null);

    $codes = fn ($user, string $day) => (new ScopedSchools($user, CarbonImmutable::parse($day)))->schools()->pluck('code')->all();

    expect($codes($deoOld, '2026-08-31'))->toBe(['06001001'])
        ->and($codes($deoNew, '2026-08-31'))->toBe([])
        ->and($codes($deoOld, '2026-09-01'))->toBe([])
        ->and($codes($deoNew, '2026-09-01'))->toBe(['06001001']);
});

test('AC3: history is append-only: earlier periods are never rewritten', function () {
    Registries::service()->reassign($this->actor, $this->school, $this->new->id, CarbonImmutable::parse('2026-09-01'), 'Boundary change', null);

    expect(fn () => Registries::service()->reassign($this->actor, $this->school, $this->old->id, CarbonImmutable::parse('2026-08-15'), 'Backdate', null))
        ->toThrow(RegistryRefused::class, 'Earlier history is never rewritten')
        ->and(fn () => Registries::service()->reassign($this->actor, $this->school, $this->new->id, CarbonImmutable::parse('2026-10-01'), 'Same', null))
        ->toThrow(RegistryRefused::class, 'already assigned');

    $closed = SchoolDistrictAssignment::query()->whereNotNull('effective_to')->sole();
    $closed->effective_to = CarbonImmutable::parse('2026-07-01');
    expect(fn () => $closed->save())->toThrow(LogicException::class, 'append-only')
        ->and(fn () => $closed->fresh()->delete())->toThrow(LogicException::class);
});

test('AC3 D-39: a district rename changes only the name', function () {
    Registries::service()->rename($this->actor, $this->old, 'District One (renamed)', 'Official rename');

    expect($this->old->fresh()->code)->toBe('06001')->and($this->old->fresh()->name)->toBe('District One (renamed)')
        ->and($this->school->fresh()->code)->toBe('06001001')
        ->and(app(CurrentDistrict::class)->currentDistrictOn($this->school->fresh())->id)->toBe($this->old->id);
});

test('AC3 D-39: a merge creates a new district and reassigns schools by dated assignment; no code is edited or reused', function () {
    $other = Registries::school($this->actor, $this->new, 'Other School', CarbonImmutable::parse('2026-01-05'));
    $merged = Registries::district($this->actor, $this->county, 'Merged District');   // 06003
    $from = CarbonImmutable::parse('2027-01-01');

    foreach ([$this->school, $other] as $school) {
        Registries::service()->reassign($this->actor, $school, $merged->id, $from, 'Districts 06001 and 06002 merged', 'Merger decision 2026/12');
    }
    Registries::service()->setStatus($this->actor, $this->old, RegistryStatus::Inactive, 'Merged into 06003');
    Registries::service()->setStatus($this->actor, $this->new, RegistryStatus::Inactive, 'Merged into 06003');

    $resolver = app(CurrentDistrict::class);
    expect($merged->code)->toBe('06003')
        ->and([$this->school->fresh()->code, $other->fresh()->code])->toBe(['06001001', '06002001'])
        ->and($resolver->currentDistrictOn($this->school->fresh(), $from)->code)->toBe('06003')
        ->and($resolver->currentDistrictOn($other->fresh(), $from->subDay())->code)->toBe('06002')
        ->and([$this->old->fresh()->code, $this->new->fresh()->code])->toBe(['06001', '06002'])
        ->and(Registries::district($this->actor, $this->county, 'After merge')->code)->toBe('06004'); // 06001/06002 never reused
});
