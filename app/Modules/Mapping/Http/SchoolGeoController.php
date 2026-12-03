<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Http;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Mapping\Actions\MapAuthority;
use App\Modules\Mapping\Geo\GeoCache;
use App\Modules\Mapping\Geo\GeoFilters;
use App\Modules\Mapping\Geo\GeoJson;
use App\Modules\Mapping\Geo\PlatformSchoolGeo;
use App\Modules\Mapping\Governance\GovernanceSchoolGeo;
use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\PlatformAdmin\Livewire\SchoolsTable;
use App\Support\Errors\Problem;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * GET /api/v1/{platform|governance}/schools/geo?bbox=&filters (§8.8.4, MAP-03). Authenticated (route chain), authorized
 * here on every request (domain + map.view + School Network Mapping feature state), scope-filtered on the server,
 * field-minimised per domain, capped (alt.mapping.geo.max_features) and cached per scope, bbox and filter. The full
 * registry is never sent to the browser. The public map does not exist until EV-12 is closed (Prompt 33).
 */
final class SchoolGeoController
{
    public function __construct(private readonly MapAuthority $authority, private readonly GeoCache $cache) {}

    public function platform(Request $request): JsonResponse
    {
        $user = $request->user('platform');
        if (! $user instanceof CentralUser || ! $this->authority->allowsPlatform($user, MapAuthority::VIEW)) {
            return Problem::response(403, 'Not permitted', 'You are not permitted to view the School Network Map.');
        }
        $filters = $this->filters($request);
        if ($filters instanceof JsonResponse) {
            return $filters;
        }
        $cap = (int) config('alt.mapping.geo.max_features');
        $links = app(OnboardingAuthority::class)->allowsAny($user, ...SchoolsTable::PERMISSIONS);
        $body = $this->cache->remember('platform', PlatformSchoolGeo::SCOPE.($links ? ':links' : ''), $filters->toArray(), function () use ($filters, $cap, $links) {
            $result = (new PlatformSchoolGeo(CarbonImmutable::now('UTC')))->located($filters, $cap);
            $url = $links ? fn (object $row) => $row->kind === 'school' ? route('platform.console.school', ['code' => $row->id]) : route('platform.onboarding.show', ['reference' => $row->id]) : null;

            return GeoJson::collection($result, GeoJson::PLATFORM_FIELDS, $cap, $url);
        });

        return $this->respond($body);
    }

    public function governance(Request $request): JsonResponse
    {
        $user = $request->user('governance');
        if (! $user instanceof CentralUser || ! $this->authority->allowsGovernance($user)) {
            return Problem::response(403, 'Not permitted', 'You are not permitted to view this map.');
        }
        $filters = $this->filters($request);
        if ($filters instanceof JsonResponse) {
            return $filters;
        }
        $cap = (int) config('alt.mapping.geo.max_features');
        $repository = new GovernanceSchoolGeo($user, CarbonImmutable::now('UTC'));
        $body = $this->cache->remember('governance', $repository->scopeHash(), $filters->toArray(),
            fn () => GeoJson::collection($repository->located($filters, $cap), GeoJson::GOVERNANCE_FIELDS, $cap));

        return $this->respond($body);
    }

    private function filters(Request $request): GeoFilters|JsonResponse
    {
        try {
            return GeoFilters::fromInput($request->query());
        } catch (ValidationException $e) {
            return Problem::response(422, 'Invalid map request', null, ['errors' => $e->errors()]);
        }
    }

    /** @param array<string, mixed> $body */
    private function respond(array $body): JsonResponse
    {
        return response()->json($body, 200, ['Content-Type' => 'application/geo+json', 'Cache-Control' => 'private, no-store']);
    }
}
