<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Geo;

use JsonException;
use RuntimeException;

/**
 * Locally held country-boundary data for the point-in-country check (§8.8.2, EV-13). Used ONLY when
 * alt.mapping.boundary.authoritative is true and a GeoJSON Polygon or MultiPolygon file is configured: until
 * AfroLandTech supplies authoritative boundary data (EV-13), nothing is loaded and no boundary claim is made.
 * Ray casting on [lon, lat] rings (holes respected); no spatial database (§8.8.3 "No PostGIS").
 */
final class BoundaryData
{
    /** @var list<list<list<array{0: float, 1: float}>>>|null polygons → rings → points */
    private ?array $polygons = null;

    public function authoritative(): bool
    {
        return (bool) config('alt.mapping.boundary.authoritative') && is_string(config('alt.mapping.boundary.path'))
            && config('alt.mapping.boundary.path') !== '';
    }

    public function contains(float $lon, float $lat): bool
    {
        foreach ($this->polygons() as $rings) {
            if ($rings === [] || ! $this->inRing($lon, $lat, $rings[0])) {
                continue;
            }
            $inHole = false;
            foreach (array_slice($rings, 1) as $hole) {
                $inHole = $inHole || $this->inRing($lon, $lat, $hole);
            }
            if (! $inHole) {
                return true;
            }
        }

        return false;
    }

    /** @return list<list<list<array{0: float, 1: float}>>> */
    private function polygons(): array
    {
        if ($this->polygons !== null) {
            return $this->polygons;
        }
        $path = (string) config('alt.mapping.boundary.path');
        $raw = is_file($path) ? file_get_contents($path) : false;
        if ($raw === false) {
            throw new RuntimeException('The configured boundary file cannot be read.');
        }
        try {
            $json = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('The configured boundary file is not valid GeoJSON.', 0, $e);
        }
        $geometry = $json['type'] === 'Feature' ? $json['geometry'] : ($json['type'] === 'FeatureCollection' ? ($json['features'][0]['geometry'] ?? null) : $json);
        $polygons = match ($geometry['type'] ?? null) {
            'Polygon' => [$geometry['coordinates']],
            'MultiPolygon' => $geometry['coordinates'],
            default => throw new RuntimeException('The boundary file must hold a Polygon or MultiPolygon.'),
        };

        return $this->polygons = array_map(fn ($rings) => array_map(fn ($ring) => array_map(fn ($p) => [(float) $p[0], (float) $p[1]], $ring), $rings), $polygons);
    }

    /** @param list<array{0: float, 1: float}> $ring */
    private function inRing(float $x, float $y, array $ring): bool
    {
        $inside = false;
        $n = count($ring);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$xi, $yi] = $ring[$i];
            [$xj, $yj] = $ring[$j];
            if ((($yi > $y) !== ($yj > $y)) && ($x < ($xj - $xi) * ($y - $yi) / (($yj - $yi) ?: 1e-12) + $xi)) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
}
