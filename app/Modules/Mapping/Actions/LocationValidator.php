<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Actions;

use App\Modules\Mapping\Geo\BoundaryData;

/**
 * Coordinate validation (§8.8.2 "coordinate format and range; plausibility; and, where reliable Liberia
 * country-boundary data is held locally, a point-in-country check", MAP-01).
 *
 *  - Format: decimal degrees, at most 8 decimal places in, stored with 6 (about 0.1 m). Range: latitude −90…90,
 *    longitude −180…180. (0, 0) is refused: it is what a failed device fix or an empty form produces.
 *  - Plausibility: a generous box per country (alt.mapping.plausibility). Outside it is a WARNING the maker confirms
 *    (with a hint when the numbers look swapped or lost their minus sign); it is never proof and never a boundary
 *    check (§8.8.2). A device accuracy above alt.mapping.accuracy_warning_m is a warning too.
 *  - Point-in-country: only when BoundaryData holds AUTHORITATIVE data (EV-13). Otherwise the result says
 *    "not_available" and no boundary claim is made, in the interface or in any record.
 */
final class LocationValidator
{
    private const DECIMAL = '/^-?\d{1,3}(\.\d{1,8})?$/';

    public function __construct(private readonly BoundaryData $boundary) {}

    public function check(LocationInput $input, ?string $countryCode): LocationCheck
    {
        $errors = [];
        $warnings = [];
        $lat = $this->number($input->latitude, -90, 90, 'latitude', 'Latitude', $errors);
        $lon = $this->number($input->longitude, -180, 180, 'longitude', 'Longitude', $errors);

        $accuracy = null;
        if ($input->accuracyM !== null) {
            if (! is_numeric($input->accuracyM) || (float) $input->accuracyM < 0 || (float) $input->accuracyM > 100000) {
                $errors['accuracy_m'] = 'The reported accuracy must be a number of metres.';
            } else {
                $accuracy = number_format((float) $input->accuracyM, 1, '.', '');
                if ((float) $accuracy > (float) config('alt.mapping.accuracy_warning_m')) {
                    $warnings[] = "The device reported an accuracy of about {$accuracy} m. Move the pin to the school or type the coordinates if you can.";
                }
            }
        }

        if ($lat !== null && $lon !== null && (float) $lat === 0.0 && (float) $lon === 0.0) {
            $errors['latitude'] = 'Latitude 0 and longitude 0 is not a school location. Capture the location again or type it.';
        }

        $boundary = LocationCheck::BOUNDARY_NOT_AVAILABLE;
        if ($errors === [] && $lat !== null && $lon !== null) {
            $warnings = [...$warnings, ...$this->plausibility((float) $lat, (float) $lon, $countryCode)];
            if ($this->boundary->authoritative()) {
                if ($this->boundary->contains((float) $lon, (float) $lat)) {
                    $boundary = LocationCheck::BOUNDARY_INSIDE;
                } else {
                    $errors['latitude'] = 'This point is outside the country according to the boundary data held by AfroLandTech.';
                }
            }
        }

        return new LocationCheck($lat, $lon, $accuracy, $errors, $warnings, $boundary);
    }

    /** @param array<string, string> $errors */
    private function number(string $value, int $min, int $max, string $field, string $label, array &$errors): ?string
    {
        $value = str_replace(',', '.', trim($value));
        if ($value === '') {
            $errors[$field] = "{$label} is required.";

            return null;
        }
        if (preg_match(self::DECIMAL, $value) !== 1) {
            $errors[$field] = "{$label} must be in decimal degrees, for example ".($field === 'latitude' ? '6.300774' : '-10.797160').'.';

            return null;
        }
        $number = (float) $value;
        if ($number < $min || $number > $max) {
            $errors[$field] = "{$label} must be between {$min} and {$max}.";

            return null;
        }

        return number_format(round($number, 6), 6, '.', '');
    }

    /** @return list<string> */
    private function plausibility(float $lat, float $lon, ?string $countryCode): array
    {
        /** @var array<string, array{min_lat: float, max_lat: float, min_lon: float, max_lon: float}> $regions */
        $regions = (array) config('alt.mapping.plausibility');
        $box = $countryCode !== null ? ($regions[$countryCode] ?? null) : null;
        if ($box === null || $this->inside($lat, $lon, $box)) {
            return [];
        }

        $hint = match (true) {
            $this->inside($lon, $lat, $box) => ' The latitude and longitude look swapped.',
            $this->inside($lat, -$lon, $box) => ' The longitude may be missing its minus sign (west is negative).',
            $this->inside(-$lat, $lon, $box) => ' The latitude may have the wrong sign (north is positive).',
            default => '',
        };

        return ['This point is far from where schools in this country are expected.'.$hint.' Check it before you continue.'];
    }

    /** @param array{min_lat: float, max_lat: float, min_lon: float, max_lon: float} $box */
    private function inside(float $lat, float $lon, array $box): bool
    {
        return $lat >= $box['min_lat'] && $lat <= $box['max_lat'] && $lon >= $box['min_lon'] && $lon <= $box['max_lon'];
    }
}
