<?php

declare(strict_types=1);

use App\Modules\Mapping\Actions\LocationCheck;
use App\Modules\Mapping\Actions\LocationInput;
use App\Modules\Mapping\Actions\LocationValidator;
use App\Modules\Mapping\Geo\BoundaryData;
use App\Modules\Mapping\Models\CaptureMethod;

// Prompt 14 (§8.8.2, MAP-01, GEO-06, EV-13): coordinate format and range, the (0, 0) refusal, the plausibility box as a
// warning only (never proof of location), the accuracy warning, and the point-in-country check that runs only with
// authoritative boundary data held locally.

function p14Check(string $lat, string $lon, ?string $accuracy = null, ?string $country = 'LR'): LocationCheck
{
    return app(LocationValidator::class)->check(new LocationInput($lat, $lon, CaptureMethod::Manual, $accuracy), $country);
}

test('valid decimal degrees are normalised to six decimal places (DECIMAL(9,6))', function () {
    $check = p14Check('6.3007744', '-10,79716');

    expect($check->passes())->toBeTrue()->and($check->latitude)->toBe('6.300774')->and($check->longitude)->toBe('-10.797160')
        ->and($check->warnings)->toBe([])->and($check->boundary)->toBe(LocationCheck::BOUNDARY_NOT_AVAILABLE);
});

test('format and range errors refuse the location', function (string $lat, string $lon, string $field) {
    expect(p14Check($lat, $lon)->errors)->toHaveKey($field);
})->with([
    'empty latitude' => ['', '-10.1', 'latitude'],
    'text' => ['six', '-10.1', 'latitude'],
    'degrees-minutes' => ["6°18'", '-10.1', 'latitude'],
    'too many decimals' => ['6.123456789', '-10.1', 'latitude'],
    'latitude above 90' => ['91', '-10.1', 'latitude'],
    'longitude below -180' => ['6.3', '-181', 'longitude'],
    'exponent' => ['6e1', '-10.1', 'latitude'],
]);

test('(0, 0), the usual failed-GPS value, is refused', function () {
    expect(p14Check('0', '0')->errors)->toHaveKey('latitude')
        ->and(p14Check('0.000000', '0.0')->passes())->toBeFalse();
});

test('a point outside the country\'s plausibility box is a warning with a hint, never a refusal or a boundary claim', function (string $lat, string $lon, string $hint) {
    $check = p14Check($lat, $lon);

    expect($check->passes())->toBeTrue()->and($check->warnings)->toHaveCount(1)
        ->and($check->warnings[0])->toContain($hint)->and($check->boundary)->toBe(LocationCheck::BOUNDARY_NOT_AVAILABLE);
})->with([
    'swapped' => ['-10.797160', '6.300774', 'swapped'],
    'missing minus on longitude' => ['6.300774', '10.797160', 'minus sign'],
    'wrong sign of latitude' => ['-6.300774', '-10.797160', 'wrong sign'],
    'far away' => ['51.5', '-0.12', 'far from'],
]);

test('no plausibility box applies when the school\'s country has none configured', function () {
    expect(p14Check('51.5', '-0.12', null, 'XX')->warnings)->toBe([])
        ->and(p14Check('51.5', '-0.12', null, null)->warnings)->toBe([]);
});

test('a reported device accuracy above the threshold is a warning; a nonsense accuracy is an error', function () {
    expect(p14Check('6.3', '-10.8', '250')->warnings[0])->toContain('250.0 m')
        ->and(p14Check('6.3', '-10.8', '20')->warnings)->toBe([])
        ->and(p14Check('6.3', '-10.8', '-5')->errors)->toHaveKey('accuracy_m');
});

test('without authoritative boundary data (EV-13 open) no boundary check runs, even when a path is configured', function () {
    config(['alt.mapping.boundary.authoritative' => false, 'alt.mapping.boundary.path' => base_path('tests/Fixtures/Mapping/boundary-square.geojson')]);

    expect(app(BoundaryData::class)->authoritative())->toBeFalse()
        ->and(p14Check('8.5', '-11.5')->boundary)->toBe(LocationCheck::BOUNDARY_NOT_AVAILABLE)
        ->and(p14Check('8.5', '-11.5')->passes())->toBeTrue();
});

test('with authoritative boundary data the point-in-country check refuses outside points and respects holes', function () {
    config(['alt.mapping.boundary.authoritative' => true, 'alt.mapping.boundary.path' => base_path('tests/Fixtures/Mapping/boundary-square.geojson')]);
    app()->forgetInstance(BoundaryData::class);

    expect(p14Check('6.8', '-9.8')->boundary)->toBe(LocationCheck::BOUNDARY_INSIDE)
        ->and(p14Check('8.5', '-11.5')->errors)->toHaveKey('latitude')
        ->and(p14Check('6.5', '-9.5')->errors)->toHaveKey('latitude'); // inside the hole
});
