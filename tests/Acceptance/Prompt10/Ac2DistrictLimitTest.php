<?php

declare(strict_types=1);

use App\Modules\Registry\Codes\RegistryRefused;
use App\Modules\Registry\Models\CodeCounter;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\School;
use App\Support\Audit\AuditEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Registry\Registries;

// AC2 (§8.5, §10.2.2 B, §33.6 "creation of a 100th district in a county refused", D-52, GEO-02): a county can never have
// more than 99 districts; the platform warns as any parent approaches its limit (Q-022: threshold in configuration,
// defaults 90 / 90 / 900), and also refuses the 100th county and the 1000th school of a district.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actor = Registries::actor();
});

test('AC2 §33.6 D-52: the 100th district in a county is refused; warnings fire from the 90th', function () {
    Log::spy();
    $county = Registries::county($this->actor, 'Full County');

    $warnings = [];
    for ($i = 1; $i <= 99; $i++) {
        $result = Registries::service()->registerDistrict($this->actor, $county->id, sprintf('District %02d', $i));
        $warnings[$i] = $result->warnings;
    }

    expect($warnings[89])->toBe([])
        ->and($warnings[90])->toHaveCount(1)->and($warnings[90][0])->toContain('90 of 99 districts')->toContain('Only 9 more')
        ->and($warnings[99][0])->toContain('The limit is reached')
        ->and(District::query()->where('county_id', $county->id)->max('code'))->toBe('01099');

    expect(fn () => Registries::district($this->actor, $county, 'District 100'))
        ->toThrow(RegistryRefused::class, 'can never have more than 99 districts');
    expect(District::query()->where('county_id', $county->id)->count())->toBe(99)
        ->and(CodeCounter::query()->where('scope_id', $county->id)->value('next_value'))->toBe(100) // unchanged by the refusal
        ->and(AuditEvent::query()->where('action', 'registry.limit_approaching')->count())->toBe(10);
    Log::shouldHaveReceived('warning')->with('registry.limit_approaching', Mockery::any())->times(10);
});

test('AC2: the 100th county is refused, with near-limit warnings', function () {
    // The counter is the only source of the next number; moving it forward stands in for 97 earlier counties.
    CodeCounter::query()->where('scope_type', 'platform')->update(['next_value' => 98]);

    $c98 = Registries::service()->registerCounty($this->actor, 'County 98');
    $c99 = Registries::service()->registerCounty($this->actor, 'County 99');

    expect($c98->record->code)->toBe('98')->and($c98->warnings[0])->toContain('98 of 99 counties')
        ->and($c99->record->code)->toBe('99')->and($c99->warnings[0])->toContain('limit is reached');
    expect(fn () => Registries::county($this->actor, 'County 100'))->toThrow(RegistryRefused::class, '99 counties');
    expect(County::query()->count())->toBe(2);
});

test('AC2: the 1000th school in a district is refused, with near-limit warnings', function () {
    $district = Registries::district($this->actor, Registries::county($this->actor, 'C'), 'D');
    CodeCounter::query()->where('scope_type', 'district')->where('scope_id', $district->id)->update(['next_value' => 899]);

    $s899 = Registries::service()->registerSchool($this->actor, $district->id, 'School 899');
    $s900 = Registries::service()->registerSchool($this->actor, $district->id, 'School 900');
    CodeCounter::query()->where('scope_type', 'district')->where('scope_id', $district->id)->update(['next_value' => 999]);
    $s999 = Registries::service()->registerSchool($this->actor, $district->id, 'School 999');

    expect($s899->warnings)->toBe([])
        ->and($s900->warnings[0])->toContain('900 of 999 schools')
        ->and($s999->record->code)->toBe('01001999');
    expect(fn () => Registries::school($this->actor, $district, 'School 1000'))->toThrow(RegistryRefused::class, '999 schools');
    expect(School::query()->count())->toBe(3);
});

test('AC2: the warning threshold is configuration (Q-022); the limits are not', function () {
    config()->set('alt.registry.warn_at.county', 2);
    $county = Registries::county($this->actor, 'C');

    expect(Registries::service()->registerDistrict($this->actor, $county->id, 'One')->warnings)->toBe([])
        ->and(Registries::service()->registerDistrict($this->actor, $county->id, 'Two')->warnings[0])->toContain('2 of 99');
});

test('AC2: the county page shows the near-limit warning to the administrator', function () {
    $admin = Registries::admin();
    $actor = Registries::actor($admin);
    $county = Registries::county($actor, 'Near Limit');
    CodeCounter::query()->where('scope_type', 'county')->where('scope_id', $county->id)->update(['next_value' => 91]);

    Identities::fullySignedIn($admin);
    $this->get(route('platform.registry.county', ['county' => $county->code]))->assertOk()
        ->assertSee('close to the 99-district limit')->assertSee('90 of 99');
});
