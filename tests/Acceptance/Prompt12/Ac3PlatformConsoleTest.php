<?php

declare(strict_types=1);

use App\Modules\Onboarding\Models\SchoolCategory;
use App\Modules\Onboarding\Models\SchoolLevel;
use App\Modules\PlatformAdmin\Livewire\SchoolDetail;
use App\Modules\PlatformAdmin\Livewire\SchoolsConsole;
use App\Modules\PlatformAdmin\Livewire\SchoolsTable;
use App\Modules\PlatformAdmin\Support\PlatformSchools;
use App\Modules\Registry\Models\School;
use App\Modules\Tenancy\Actions\ChangeTenantStatus;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Support\Audit\AuditEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\Onboarding\Onboarding;

// AC3 (PLT-01, GEO-05, §8.2, §8.5): the platform console lists, filters and shows tenant details with history.

uses(RefreshDatabase::class);

beforeEach(function () {
    $bong = Onboarding::district('Bong County', 'District One');
    $nimba = Onboarding::district('Nimba County', 'Sanniquellie District');
    $this->a = Onboarding::provisioned($bong, ['school_name' => 'Gbarnga Mission Academy']);
    $this->b = Onboarding::provisioned($nimba, ['school_name' => 'Ganta Public School', 'category_id' => SchoolCategory::query()->where('key', 'government')->value('id'),
        'level_ids' => SchoolLevel::query()->where('key', 'senior_high')->pluck('id')->all(), 'estimated_enrolment' => 900]);
    $this->codeA = School::query()->findOrFail($this->a->school_id)->code;
    $this->codeB = School::query()->findOrFail($this->b->school_id)->code;
    $this->staff = Onboarding::staff(['onboarding.manage', 'tenant.provision']);
});

test('AC3: the console lists schools with platform totals and placeholders instead of invented figures', function () {
    Livewire::actingAs($this->staff, 'platform');
    Livewire::test(SchoolsConsole::class)->assertOk()
        ->assertSee('Schools on the platform')->assertSee('1,320')
        ->assertSee('Available after Prompt 37')->assertSee('Available after Prompt 18')->assertSee('Available after Prompt 30');
    Livewire::withoutLazyLoading()->test(SchoolsTable::class)->assertSee('Gbarnga Mission Academy')->assertSee('Ganta Public School');
});

test('AC3: search and every filter narrow the list (county, district, category, level, tenant status)', function () {
    $schools = app(PlatformSchools::class);
    $codes = fn (array $f, string $s = '') => $schools->query($f, $s)->orderBy('s.code')->pluck('s.code')->all();
    $countyA = substr($this->codeA, 0, 2);
    $districtB = substr($this->codeB, 0, 5);

    expect($codes([]))->toBe([$this->codeA, $this->codeB])
        ->and($codes(['county' => $countyA]))->toBe([$this->codeA])
        ->and($codes(['district' => $districtB]))->toBe([$this->codeB])
        ->and($codes(['category' => 'government']))->toBe([$this->codeB])
        ->and($codes(['level' => 'primary']))->toBe([$this->codeA])
        ->and($codes(['level' => 'senior_high']))->toBe([$this->codeB])
        ->and($codes([], 'Gbarnga'))->toBe([$this->codeA])
        ->and($codes(['county' => "06' OR 1=1 --"]))->toBe([$this->codeA, $this->codeB]); // malformed filter = no filter

    app(ChangeTenantStatus::class)(Onboarding::tenant($this->b), TenantStatus::Suspended, 'Test: unpaid', null);
    expect($codes(['tenant_status' => 'suspended']))->toBe([$this->codeB])->and($codes(['tenant_status' => 'active']))->toBe([$this->codeA]);

    Livewire::actingAs($this->staff, 'platform');
    Livewire::withoutLazyLoading()->test(SchoolsTable::class)->set('filters.category', 'government')->assertSee('Ganta Public School')->assertDontSee('Gbarnga Mission Academy');
});

test('AC3: a school page shows lifecycle, database status, profile, status history and audit history, never credentials or the tenant id', function () {
    $tenant = Onboarding::tenant($this->a);
    Livewire::actingAs(Onboarding::staff(['onboarding.manage', 'audit.view']), 'platform');

    $page = Livewire::test(SchoolDetail::class, ['code' => $this->codeA])->assertOk()
        ->assertSee('Gbarnga Mission Academy')->assertSee('Ready')->assertSee('Mission')->assertSee('Primary, Junior High')
        ->assertSee('Pending')->assertSee('Unpublished')->assertSee('onboarding.provisioned')->assertSee('Registered')
        ->assertDontSee($tenant->id)->assertDontSee($tenant->database()->first()->password)->assertDontSee($tenant->database()->first()->username);
    // Without contact access the Principal stays hidden.
    $page->assertSee('Contact details are restricted')->assertDontSee('Musu Kollie');
});

test('AC3: Principal contacts show only with onboarding.contacts_view, and viewing them is audited', function () {
    Livewire::actingAs($viewer = Onboarding::staff(['onboarding.manage', 'onboarding.contacts_view']), 'platform');
    Livewire::test(SchoolDetail::class, ['code' => $this->codeA])->assertSee('Musu Kollie')->assertSee('(current)');

    expect(AuditEvent::query()->where('action', 'onboarding.contacts_viewed')->where('actor_id', $viewer->id)->where('sensitive_read', true)->exists())->toBeTrue();
});

test('AC3: the console refuses platform staff without a console permission, and unknown codes are 404', function () {
    Livewire::actingAs(Onboarding::staff(['features.activate']), 'platform');
    Livewire::test(SchoolsConsole::class)->assertForbidden();
    Livewire::test(SchoolDetail::class, ['code' => $this->codeA])->assertForbidden();

    Livewire::actingAs($this->staff, 'platform');
    Livewire::test(SchoolDetail::class, ['code' => '99999999'])->assertNotFound();
});
