<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Geo;

use Closure;

/**
 * GeoJSON FeatureCollection of map points (§8.8.4 "return GeoJSON with coordinates in [longitude, latitude] order").
 * Properties are an explicit allow-list per caller, never a copy of a row; "meta" (a GeoJSON foreign member) says how
 * many points matched and whether the response was capped, so the browser asks the user to zoom in or filter.
 */
final class GeoJson
{
    public const PLATFORM_FIELDS = ['id', 'kind', 'name', 'county', 'county_code', 'district', 'district_code', 'category', 'levels',
        'verification', 'tenant_status', 'onboarding', 'correction_pending', 'url'];

    public const GOVERNANCE_FIELDS = ['id', 'name', 'county', 'county_code', 'district', 'district_code', 'category', 'levels'];

    /**
     * @param  array{total: int, rows: list<object>}  $result
     * @param  list<string>  $fields
     * @param  (Closure(object): ?string)|null  $url
     * @return array<string, mixed>
     */
    public static function collection(array $result, array $fields, int $cap, ?Closure $url = null): array
    {
        $levels = SchoolGeoRows::levels($result['rows']);
        $features = [];
        foreach ($result['rows'] as $row) {
            $all = [
                'id' => (string) $row->id, 'kind' => (string) $row->kind, 'name' => (string) $row->name,
                'county' => $row->county_name, 'county_code' => $row->county_code, 'district' => $row->district_name, 'district_code' => $row->district_code,
                'category' => $row->category_name, 'levels' => $levels[(string) $row->id] ?? [], 'verification' => (string) $row->verification,
                'tenant_status' => $row->tenant_status, 'onboarding' => (string) $row->onboarding, 'correction_pending' => (bool) $row->correction_pending,
                'url' => $url === null ? null : $url($row),
            ];
            $features[] = [
                'type' => 'Feature',
                'id' => (string) $row->id,
                'geometry' => ['type' => 'Point', 'coordinates' => [(float) $row->longitude, (float) $row->latitude]],
                'properties' => array_intersect_key($all, array_flip($fields)),
            ];
        }

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
            'meta' => ['total' => $result['total'], 'returned' => count($features), 'capped' => $result['total'] > count($features), 'cap' => $cap],
        ];
    }
}
