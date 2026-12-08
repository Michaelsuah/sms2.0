<?php

declare(strict_types=1);

use App\Modules\AcademicCalendar\Actions\AcademicYears;
use App\Modules\AcademicCalendar\Actions\StructureCorrections;
use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Livewire\CorrectionsPage;
use App\Modules\AcademicCalendar\Livewire\StructurePage;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Models\CorrectionStatus;
use App\Modules\AcademicCalendar\Models\StructureCorrectionRequest;
use App\Modules\AcademicCalendar\Structure\StructureDefinition;
use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Support\AuthGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\Identity\Identities;

// Prompt 15 §11 (TEN-03, TEN-06, ACS-01–ACS-07): school A vs school B for every new academic path. Years, structures,
// corrections and the AcademicCalendar API only ever see the RESOLVED school; ids from another school answer "not found";
// a record in one school never locks another school's structure; the tables exist only in school databases.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->a = Academic::school('p15-iso-a');
    $this->b = Academic::school('p15-iso-b');
    $this->adminA = Academic::admin($this->a);
    $this->adminB = Academic::admin($this->b);
    [$this->yearA, $this->levelA, $this->structureA] = Identities::in($this->a, function () {
        $level = Academic::level($this->adminA);
        $year = Academic::year($this->adminA);

        return [$year, $level, Academic::structure($this->adminA, $year, [$level])];
    });
});

test('isolation: the academic tables live only in school databases', function () {
    foreach (['academic_years', 'academic_structures', 'structure_nodes', 'final_examinations', 'curriculum_versions', 'structure_correction_requests'] as $table) {
        expect(Schema::connection('central')->hasTable($table))->toBeFalse();
    }
});

test('isolation: school B sees none of A\'s years, structure or periods through the API', function () {
    Identities::in($this->b, function () {
        $api = app(AcademicCalendar::class);
        expect($api->years())->toBe([])
            ->and($api->year($this->yearA->id))->toBeNull()
            ->and($api->periods($this->yearA->id, $this->levelA->id))->toBe([])
            ->and($api->structureIdFor($this->yearA->id, $this->levelA->id))->toBeNull()
            ->and($api->isLocked($this->structureA->id))->toBeFalse()
            ->and(AcademicYear::query()->count())->toBe(0);
    });
});

test('isolation: A\'s administrator is refused while B is resolved, and nothing is written in B', function () {
    Identities::in($this->b, function () {
        expect(fn () => app(AcademicYears::class)->create($this->adminA, '2030/2031', '2030-09-01', '2031-07-31'))->toThrow(AuthorizationException::class)
            ->and(AcademicYear::query()->count())->toBe(0);
    });
});

test('isolation: A\'s structure id is not found in B, on the page and over HTTP', function () {
    Identities::in($this->b, function () {
        Livewire::actingAs($this->adminB, 'school');
        Livewire::test(StructurePage::class, ['structure' => $this->structureA->id])->assertStatus(404);
    });

    Identities::fullySignedIn($this->adminB, $this->b);
    $this->get(route('school.academic.structure', $this->structureA->id))->assertNotFound();
});

test('isolation: A\'s lock and correction stay in A; B\'s structure stays open and B cannot approve A\'s correction even with a twin user id', function () {
    $principalB = Identities::schoolUser($this->b, ['id' => Academic::principal($this->a)->id], ['principal' => null]);
    $correction = Identities::in($this->a, function () {
        app(AcademicYears::class)->activate($this->adminA, $this->yearA);
        Academic::reference(app(AcademicCalendar::class)->periods($this->yearA->id, $this->levelA->id)[0]->id);
        $config = StructureDefinition::fromStructure($this->structureA->refresh())->toArray();
        $config['nodes'][0]['label'] = 'First Semester';

        return app(StructureCorrections::class)->request($this->adminA, $this->structureA, StructureDefinition::fromArray($config), 'Use the long semester names');
    });

    Identities::in($this->b, function () use ($correction, $principalB) {
        $levelB = Academic::level($this->adminB);
        $yearB = Academic::year($this->adminB);
        $structureB = Academic::structure($this->adminB, $yearB, [$levelB]);
        expect($structureB->refresh()->locked_at)->toBeNull()
            ->and(StructureCorrectionRequest::query()->count())->toBe(0);

        Livewire::actingAs($principalB, 'school');
        $auth = AuthSession::for(session()->driver());
        $auth->begin(AuthGuard::School, ['privileged' => true, 'session_ref' => 'p15-iso', 'device_id' => null]);
        $auth->markConfirmed(AuthGuard::School);
        Livewire::test(CorrectionsPage::class)->assertDontSee($correction->reference)
            ->set('decision_reason', 'Approving from B')->call('approve', $correction->id)->assertStatus(404);
    });

    Identities::in($this->a, function () use ($correction) {
        expect($correction->refresh()->status)->toBe(CorrectionStatus::Pending)
            ->and($this->structureA->refresh()->version)->toBe(1);
    });
});
