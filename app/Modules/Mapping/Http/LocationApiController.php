<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Http;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Mapping\Actions\LocationInput;
use App\Modules\Mapping\Actions\LocationRefused;
use App\Modules\Mapping\Actions\MapAuthority;
use App\Modules\Mapping\Actions\SchoolLocations;
use App\Modules\Mapping\Models\SchoolLocation;
use App\Modules\Onboarding\Models\SchoolProfile;
use App\Modules\Registry\Models\School;
use App\Support\Errors\Problem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Location submissions as JSON (§14.7 "Coordinates can be captured offline during a visit and submitted later as
 * Pending"; Prompt 30 wires the PWA queue to these endpoints). Retryable writes: the route requires an
 * Idempotency-Key, so a queued submission replayed after a lost response never creates a second capture.
 *
 *  - POST /api/v1/platform/schools/{code}/locations: an onboarding.manage holder captures a location (D14-4).
 *  - POST /api/v1/school/location-corrections: a school proposes a correction of its OWN location; the school is the
 *    resolved one, nothing in the body selects a school.
 * Verification is never offline (§14.7 Table 81) and has no API.
 */
final class LocationApiController
{
    public function __construct(private readonly SchoolLocations $locations, private readonly MapAuthority $authority) {}

    public function capture(Request $request, string $code): JsonResponse
    {
        $user = $request->user('platform');
        if (! $user instanceof CentralUser || ! $this->authority->allowsPlatform($user, MapAuthority::CAPTURE)) {
            return Problem::response(403, 'Not permitted', 'You are not permitted to capture school locations.');
        }
        $school = preg_match('/^\d{8}$/', $code) === 1 ? School::query()->where('code', $code)->first() : null;
        $profile = $school === null ? null : SchoolProfile::query()->where('school_id', $school->id)->first();
        if ($profile === null) {
            return Problem::response(404, 'School not found');
        }

        return $this->run(fn () => $this->locations->capture($user, $profile, $this->input($request)));
    }

    public function correction(Request $request): JsonResponse
    {
        $user = $request->user('school');
        if (! $user instanceof SchoolUser || ! $this->authority->allows($user, MapAuthority::PROPOSE)) {
            return Problem::response(403, 'Not permitted', 'You are not permitted to propose a location correction.');
        }
        $reason = $request->input('reason');

        return $this->run(fn () => $this->locations->proposeCorrection($user, $this->input($request), is_string($reason) ? $reason : ''));
    }

    private function input(Request $request): LocationInput
    {
        /** @var array<string, mixed> $data */
        $data = $request->only(['latitude', 'longitude', 'method', 'accuracy_m', 'captured_at', 'offline', 'confirm_warnings', 'note']);
        try {
            return LocationInput::fromArray($data);
        } catch (\Throwable) {
            throw new LocationRefused('captured_at must be an ISO-8601 time.', ['captured_at' => 'captured_at must be an ISO-8601 time.']);
        }
    }

    /** @param \Closure(): SchoolLocation $submit */
    private function run(\Closure $submit): JsonResponse
    {
        try {
            $location = $submit();
        } catch (LocationRefused $e) {
            return Problem::response(422, $e->getMessage(), null, ['errors' => $e->errors]);
        } catch (AuthorizationException) {
            return Problem::response(403, 'Not permitted');
        }

        return response()->json(['id' => $location->id, 'status' => $location->status->value, 'latitude' => $location->latitude,
            'longitude' => $location->longitude, 'warnings' => $location->checks ?? []], 201);
    }
}
