<?php

declare(strict_types=1);

use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\FeatureManagement\Jobs\FeatureJobKind;
use App\Modules\FeatureManagement\Jobs\ForEachTenantWithFeature;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\Identity\Support\AuthGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\FeatureManagement\SampleLoanJob;
use Tests\Fixtures\Identity\Identities;

// AC4 (FEA-04, §8.7.4 Table 12, §11 "a module that is not activated adds zero footprint — no menu items, no background
// jobs"): inactive modules show no menus and run no jobs; Read-only runs only retention and export jobs.

uses(RefreshDatabase::class);

beforeEach(function () {
    SampleLoanJob::$ran = [];
    $this->admin = Features::platformUser();
    $this->school = Features::sampleSchool('ac4');
    $this->librarian = Identities::schoolUser($this->school, [], ['librarian' => null]);
    app(DomainMenu::class)->register(new MenuItem(AuthGuard::School, 'Library', 'school.home', 'library.manage'));
});

function libraryMenu($test): array
{
    return Identities::in($test->school, fn () => array_values(array_map(fn (MenuItem $i) => $i->label,
        array_filter(app(DomainMenu::class)->for(AuthGuard::School, $test->librarian), fn (MenuItem $i) => $i->label === 'Library'))));
}

function runSampleJob($test, string $kind = 'regular'): void
{
    dispatch((new SampleLoanJob($kind))->forTenant($test->school));
}

test('AC4: an inactive module shows no menu entry; activation shows it; Inactive hides it again', function () {
    expect(libraryMenu($this))->toBe([]);

    Features::activate($this->admin, $this->school);
    expect(libraryMenu($this))->toBe(['Library']);

    Features::deactivate($this->admin, $this->school, FeatureState::ReadOnly);
    expect(libraryMenu($this))->toBe(['Library']); // Read-only: records stay viewable

    Features::deactivate($this->admin, $this->school, FeatureState::Inactive);
    expect(libraryMenu($this))->toBe([]);
});

test('AC4: an inactive module runs no background jobs; an active one does', function () {
    runSampleJob($this);
    expect(SampleLoanJob::$ran)->toBe([]);

    Features::activate($this->admin, $this->school);
    runSampleJob($this);
    expect(SampleLoanJob::$ran)->toBe(['regular:'.$this->school->id]);

    Features::deactivate($this->admin, $this->school, FeatureState::Inactive);
    runSampleJob($this);
    runSampleJob($this, 'retention');
    runSampleJob($this, 'export');
    expect(SampleLoanJob::$ran)->toBe(['regular:'.$this->school->id]);
});

test('AC4: Read-only stops regular jobs but keeps retention and export jobs (§8.7.4)', function () {
    Features::activate($this->admin, $this->school);
    Features::deactivate($this->admin, $this->school, FeatureState::ReadOnly);

    runSampleJob($this);
    runSampleJob($this, 'retention');
    runSampleJob($this, 'export');

    expect(SampleLoanJob::$ran)->toBe(['retention:'.$this->school->id, 'export:'.$this->school->id]);
});

test('AC4: scheduled per-school work of a module skips schools where it is not active', function () {
    $other = Features::sampleSchool('ac4-other');
    Features::activate($this->admin, $other);

    $ran = app(ForEachTenantWithFeature::class)->run('library.overdue', 'library', FeatureJobKind::Regular, fn () => null);

    expect($ran)->toBe([$other->key]);
});

test('AC4: the job kind table matches §8.7.4', function () {
    expect(FeatureJobKind::Regular->allowedIn(FeatureState::Active))->toBeTrue()
        ->and(FeatureJobKind::Regular->allowedIn(FeatureState::ReadOnly))->toBeFalse()
        ->and(FeatureJobKind::Retention->allowedIn(FeatureState::ReadOnly))->toBeTrue()
        ->and(FeatureJobKind::Export->allowedIn(FeatureState::ReadOnly))->toBeTrue()
        ->and(FeatureJobKind::Retention->allowedIn(FeatureState::Inactive))->toBeFalse()
        ->and(FeatureJobKind::Regular->allowedIn(FeatureState::Scheduled))->toBeFalse();
});
