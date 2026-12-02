<?php

declare(strict_types=1);

use App\Modules\Registry\Console\ImportCountiesCommand;
use App\Modules\Registry\Models\County;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Registry\Registries;

// AC5 (§26.2 row 5, EV-05, §8.5): the official county list is not invented. No county is seeded; counties are loaded
// by an import that keeps the order AfroLandTech specifies; the example file is marked as needing confirmation and is
// refused outside local/testing; the screens label the registry "AfroLandTech-maintained".

uses(RefreshDatabase::class);

const P10_EXAMPLE = 'database/seeders/data/counties.example.csv';

function p10Csv(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'p10').'.csv';
    file_put_contents($path, $content);

    return $path;
}

test('AC5 EV-05: no county list is seeded by the migrations', function () {
    expect(County::query()->count())->toBe(0);
});

test('AC5 EV-05: the example file carries the warning header and the example marker', function () {
    $text = (string) file_get_contents(base_path(P10_EXAMPLE));

    expect(strtok($text, "\n"))->toBe(ImportCountiesCommand::EXAMPLE_MARKER)
        ->and($text)->toContain('NOT AN OFFICIAL LIST')->toContain('EV-05')->toContain('NEEDS AFROLANDTECH CONFIRMATION');
});

test('AC5 §8.5 manual check: importing the example keeps the file order and the codes follow it', function () {
    $this->artisan('registries:import-counties', ['file' => base_path(P10_EXAMPLE)])
        ->expectsOutputToContain('EV-05')->assertSuccessful();

    $names = array_values(array_filter(array_map(fn ($l) => trim(explode(',', $l)[0]), file(base_path(P10_EXAMPLE), FILE_IGNORE_NEW_LINES)),
        fn ($n) => $n !== '' && ! str_starts_with($n, '#') && $n !== 'name'));
    $codes = County::query()->orderBy('code')->pluck('name', 'code')->all();

    expect(array_values($codes))->toBe($names)
        ->and(array_keys($codes)[0])->toBe('01')->and(count($codes))->toBe(15);
});

test('AC5 §8.5: the order AfroLandTech specifies produces the intended codes (06 = Bong when Bong is sixth)', function () {
    $file = p10Csv("name,expected_code\nAlpha,01\nBeta,02\nGamma,03\nDelta,04\nEpsilon,05\nBong,06\n");

    $this->artisan('registries:import-counties', ['file' => $file])->assertSuccessful();

    expect(County::query()->where('name', 'Bong')->value('code'))->toBe('06');
});

test('AC5: an expected code that does not match imports nothing', function () {
    $file = p10Csv("name,expected_code\nAlpha,01\nBong,06\n");

    $this->artisan('registries:import-counties', ['file' => $file])->expectsOutputToContain('not the expected 06')->assertFailed();

    expect(County::query()->count())->toBe(0);
});

test('AC5: a dry run shows the codes and imports nothing; duplicates are refused', function () {
    $this->artisan('registries:import-counties', ['file' => p10Csv("name\nAlpha\nBeta\n"), '--dry-run' => true])
        ->expectsOutputToContain('Dry run')->assertSuccessful();
    expect(County::query()->count())->toBe(0);

    $this->artisan('registries:import-counties', ['file' => p10Csv("name\nAlpha\nAlpha\n")])->assertFailed();
    $this->artisan('registries:import-counties', ['file' => p10Csv("name\nAlpha\n")])->assertSuccessful();
    $this->artisan('registries:import-counties', ['file' => p10Csv("name\nAlpha\n")])->expectsOutputToContain('already in the registry')->assertFailed();
    expect(County::query()->count())->toBe(1);
});

test('AC5 EV-05: the example file is refused outside local and testing', function () {
    app()->detectEnvironment(fn () => 'production');

    try {
        $this->artisan('registries:import-counties', ['file' => base_path(P10_EXAMPLE)])
            ->expectsOutputToContain('not an official list')->assertFailed();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    expect(County::query()->count())->toBe(0);
});

test('AC5 EV-05: every registry screen labels the registry AfroLandTech-maintained', function () {
    $admin = Registries::admin();
    $actor = Registries::actor($admin);
    $county = Registries::county($actor, 'Alpha');
    $district = Registries::district($actor, $county, 'One');
    $school = Registries::school($actor, $district, 'School');
    Identities::fullySignedIn($admin);

    foreach ([route('platform.registry.counties'), route('platform.registry.county', ['county' => '01']), route('platform.registry.districts'),
        route('platform.registry.district', ['district' => '01001']), route('platform.registry.schools'), route('platform.registry.school', ['schoolCode' => $school->code]),
        route('platform.registry.history'), route('platform.governance.assignments')] as $url) {
        $this->get($url)->assertOk()->assertSee('AfroLandTech-maintained registry')->assertSee('EV-05');
    }
});
