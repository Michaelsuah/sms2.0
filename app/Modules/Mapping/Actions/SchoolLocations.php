<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Actions;

use App\Modules\Authorization\Approvals\ApprovalOperation;
use App\Modules\Authorization\Approvals\ApprovalService;
use App\Modules\Authorization\Approvals\ApprovalStatus;
use App\Modules\Authorization\Models\CentralApprovalRequest;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Mapping\Geo\GeoCache;
use App\Modules\Mapping\Models\CaptureMethod;
use App\Modules\Mapping\Models\LocationCorrectionRequest;
use App\Modules\Mapping\Models\LocationStatus;
use App\Modules\Mapping\Models\SchoolLocation;
use App\Modules\Mapping\Models\SchoolLocationHistory;
use App\Modules\Onboarding\Actions\OnboardingService;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Modules\Onboarding\Models\SchoolProfile;
use App\Modules\Registry\Models\County;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Files\FileStore;
use App\Support\Files\PhotoSanitizer;
use App\Support\Files\StoredFile;
use App\Support\Files\UnreadablePhoto;
use App\Support\Security\SecurityAlerts;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * School location capture, correction and verification (§8.8.2 Table 13, MAP-01, D-60, §14.7).
 *
 *  - The location IN FORCE is on the school profile (the single registry, §8.5). A capture is a school_locations row;
 *    it becomes the location in force only when a DIFFERENT person with location.verify verifies it.
 *  - Before any location was verified, the newest pending capture is shown on the internal map, marked unverified
 *    (Table 13 "Internal map only, marked unverified; not public"). After that, the verified location stays in force
 *    while a correction waits and when it is rejected (Table 13 "Previous verified location stays in force").
 *  - One capture per school waits at a time; the maker withdraws it to replace it.
 *  - Maker-checker through the D-60 framework (ApprovalOperation::LocationVerification): the capture opens the request
 *    with its maker as requester; verify = approve + consume by the verifier; reject = reject with a mandatory reason.
 *    Onboarding editors who typed the coordinates are contributors and are refused as verifiers too.
 *  - Every change writes the append-only history and an audit event (platform log; a school's own proposals also in
 *    the school's log). Refusals of self-verification are audited outside any transaction and raised as security events.
 */
final class SchoolLocations
{
    public const SUBJECT = 'school_location';

    public function __construct(
        private readonly MapAuthority $authority,
        private readonly LocationValidator $validator,
        private readonly ApprovalService $approvals,
        private readonly AuditLogger $audit,
        private readonly SecurityAlerts $alerts,
        private readonly FileStore $files,
        private readonly TenantContext $context,
        private readonly GeoCache $cache,
    ) {}

    /** The country code of the school's county (GEO-06), for the plausibility hint. */
    public function countryOf(SchoolProfile|OnboardingRecord $subject): ?string
    {
        $countyId = $subject instanceof OnboardingRecord
            ? $subject->county_id
            : DB::connection('central')->table('districts')->where('id', $subject->school->registration_district_id)->value('county_id');
        if (! is_string($countyId)) {
            return null;
        }
        $code = County::query()->whereKey($countyId)->first()?->country()->value('code');

        return is_string($code) ? $code : null;
    }

    public function check(LocationInput $input, ?string $countryCode): LocationCheck
    {
        return $this->validator->check($input, $countryCode);
    }

    /** Platform capture or later update by an onboarding.manage holder (D14-4). The result is Pending. */
    public function capture(CentralUser $actor, SchoolProfile $profile, LocationInput $input): SchoolLocation
    {
        $this->authority->require($actor, MapAuthority::CAPTURE, 'platform');
        $check = $this->validated($input, $this->countryOf($profile));

        return $this->submit($actor, $profile, $input, $check, 'platform', null, null);
    }

    /**
     * The coordinates typed during onboarding become the first capture when the school is provisioned (§8.5 "Location
     * … captured by map pin, device location during an onboarding visit, or manual entry"). The maker is the person who
     * created the record; every editor of the record is a contributor and may not verify it. Idempotent: a resumed
     * provisioning run finds the capture it already made. Called inside the provisioning transaction.
     */
    public function captureFromOnboarding(OnboardingRecord $record, SchoolProfile $profile, CentralUser $provisioner): ?SchoolLocation
    {
        if ($record->latitude === null || $record->longitude === null) {
            return null;
        }
        $existing = SchoolLocation::query()->where('school_profile_id', $profile->id)->where('source', 'onboarding')->first();
        if ($existing !== null) {
            return $existing;
        }
        $maker = CentralUser::query()->whereKey((string) $record->created_by)->first();
        if ($maker === null || $maker->isSuspended() || $maker->domain !== 'platform') {
            $maker = $provisioner;
        }
        $input = new LocationInput((string) $record->latitude, (string) $record->longitude,
            CaptureMethod::tryFrom((string) $record->location_method) ?? CaptureMethod::Manual,
            $record->location_accuracy_m, $record->created_at->toImmutable(), false, true, 'Entered during onboarding '.$record->reference);
        $check = $this->validator->check($input, $this->countryOf($record));
        if (! $check->passes()) {
            return null;
        }
        $contributors = array_values(array_unique([...array_map('strval', $record->editor_ids ?? []), (string) $record->created_by, $provisioner->id]));

        return $this->submit($maker, $profile, $input, $check, 'onboarding', null, null, $contributors);
    }

    /**
     * A school proposes a correction of its OWN location (§8.8.2): new coordinates, a reason, an optional photo. It is
     * Pending and never overwrites the verified location. The school is the resolved one; nothing in the request
     * selects a school (TEN-03).
     */
    public function proposeCorrection(SchoolUser $actor, LocationInput $input, string $reason, ?string $photo = null, ?string $photoExtension = null): SchoolLocation
    {
        $this->authority->require($actor, MapAuthority::PROPOSE, 'school');
        $tenantId = $this->context->tenantId() ?? throw new AuthorizationException('No school is resolved for this request.');
        $profile = SchoolProfile::forTenant($tenantId) ?? throw new LocationRefused('Your school has no onboarding profile yet. Contact AfroLandTech.');
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            throw new LocationRefused('Say in a few words why the location should change (5 to 1,000 characters).', ['reason' => 'Give a reason of 5 to 1,000 characters.']);
        }
        $check = $this->validated($input, $this->countryOf($profile));
        $photoId = $photo === null ? null : $this->storePhoto($actor, $photo, (string) $photoExtension);

        $location = $this->submit($actor, $profile, $input, $check, 'school', $tenantId, $reason);
        (new LocationCorrectionRequest)->forceFill([
            'school_profile_id' => $profile->id, 'tenant_id' => $tenantId, 'school_location_id' => $location->id,
            'requested_by' => $actor->identityId(), 'reason' => $reason, 'photo_file_id' => $photoId,
        ])->save();
        if ($photoId !== null) {
            $location->forceFill(['photo_file_id' => $photoId])->save();
        }
        $this->audit->record('mapping.location.correction_proposed', $location, after: ['school' => $profile->school->code, 'photo' => $photoId !== null],
            reason: $reason, domain: AuditDomain::School, tenant: $this->context->key(), actor: AuditActor::fromUser($actor));

        return $location;
    }

    /** Verify (D-60): approve + consume by a different person holding location.verify; the capture becomes the location in force. */
    public function verify(CentralUser $verifier, SchoolLocation $location, string $reason): SchoolLocation
    {
        [$request, $payload] = $this->beforeDecision($verifier, $location, $reason);

        return $this->central(function () use ($verifier, $location, $reason, $request, $payload) {
            $profile = SchoolProfile::query()->whereKey($location->school_profile_id)->lockForUpdate()->firstOrFail();
            $fresh = $this->lockPending($location);
            $this->approvals->approve($verifier, $request, $payload, $reason);
            $this->approvals->consume($verifier, $request, ApprovalOperation::LocationVerification, self::SUBJECT, $location->id, $payload);

            $now = CarbonImmutable::now('UTC');
            foreach (SchoolLocation::query()->where('school_profile_id', $profile->id)->where('status', LocationStatus::Verified)->lockForUpdate()->get() as $old) {
                $old->forceFill(['status' => LocationStatus::Superseded])->save();
                $this->history($profile, $old, 'superseded', $old, $old, LocationStatus::Verified->value, LocationStatus::Superseded->value, $verifier, 'Replaced by a newer verified location');
            }
            $before = [$profile->latitude, $profile->longitude, $profile->location_status];
            $fresh->forceFill(['status' => LocationStatus::Verified, 'decided_by' => $verifier->id, 'decided_at' => $now, 'decision_reason' => $reason])->save();
            $profile->forceFill(['latitude' => $fresh->latitude, 'longitude' => $fresh->longitude, 'location_status' => LocationStatus::Verified->value])->save();
            $this->historyRow($profile, $fresh, 'verified', $before[0], $before[1], $fresh->latitude, $fresh->longitude, $before[2], LocationStatus::Verified->value, 'platform', $verifier->id, $reason);
            $this->audit->record('mapping.location.verified', $fresh, before: ['latitude' => $before[0], 'longitude' => $before[1], 'status' => $before[2]],
                after: ['school' => $profile->school->code, 'latitude' => $fresh->latitude, 'longitude' => $fresh->longitude], reason: $reason, actor: AuditActor::fromUser($verifier));
            $this->cache->bump();

            return $fresh;
        });
    }

    /** Reject (Table 13: reason mandatory). A previously verified location stays in force. */
    public function reject(CentralUser $verifier, SchoolLocation $location, string $reason): SchoolLocation
    {
        [$request] = $this->beforeDecision($verifier, $location, $reason);

        return $this->central(function () use ($verifier, $location, $reason, $request) {
            $profile = SchoolProfile::query()->whereKey($location->school_profile_id)->lockForUpdate()->firstOrFail();
            $fresh = $this->lockPending($location);
            $this->approvals->reject($verifier, $request, $reason);

            $fresh->forceFill(['status' => LocationStatus::Rejected, 'decided_by' => $verifier->id, 'decided_at' => CarbonImmutable::now('UTC'), 'decision_reason' => $reason])->save();
            $this->historyRow($profile, $fresh, 'rejected', $profile->latitude, $profile->longitude, $fresh->latitude, $fresh->longitude,
                $profile->location_status, LocationStatus::Rejected->value, 'platform', $verifier->id, $reason);
            if ($profile->location_status !== LocationStatus::Verified->value) {
                // Nothing verified yet: the rejected point is no longer shown as the school's location.
                $profile->forceFill(['latitude' => null, 'longitude' => null, 'location_status' => LocationStatus::Rejected->value])->save();
            }
            $this->audit->record('mapping.location.rejected', $fresh, after: ['school' => $profile->school->code, 'location_in_force' => $profile->location_status],
                reason: $reason, actor: AuditActor::fromUser($verifier));
            $this->cache->bump();

            return $fresh;
        });
    }

    /** The maker withdraws their own pending capture (to replace it, or because it was wrong). */
    public function withdraw(Identity $maker, SchoolLocation $location, string $reason): SchoolLocation
    {
        if (! $this->isMaker($maker, $location)) {
            throw new AuthorizationException('Only the person who submitted this location can withdraw it.');
        }
        $request = $this->request($location);
        if ($request !== null && $request->status === ApprovalStatus::Pending) {
            $this->approvals->cancel($maker, $request, $reason);
        }

        return $this->close($location, LocationStatus::Withdrawn, 'withdrawn', $maker, $reason);
    }

    /** Scheduled: a capture whose D-60 request expired is closed; it must be captured again (ADR 0019 §3). */
    public function expireOverdue(): int
    {
        $count = 0;
        $pending = SchoolLocation::query()->where('status', LocationStatus::Pending)->whereNotNull('approval_request_id')->get();
        foreach ($pending as $location) {
            $request = $this->request($location);
            if ($request !== null && ($request->status === ApprovalStatus::Expired || ($request->status === ApprovalStatus::Pending && $request->expires_at->isPast()))) {
                $this->close($location, LocationStatus::Expired, 'expired', null, 'Not verified within '.config('alt.mapping.verification_ttl_days').' days');
                $count++;
            }
        }

        return $count;
    }

    public function pendingFor(SchoolProfile $profile): ?SchoolLocation
    {
        return SchoolLocation::query()->where('school_profile_id', $profile->id)->where('status', LocationStatus::Pending)->latest('submitted_at')->first();
    }

    /** True when $user may not verify $location because they made it or contributed its coordinates. */
    public function isMakerOrContributor(Identity $user, SchoolLocation $location): bool
    {
        return $this->isMaker($user, $location) || ($user instanceof CentralUser && in_array($user->id, $location->contributor_ids ?? [], true));
    }

    private function validated(LocationInput $input, ?string $country): LocationCheck
    {
        $check = $this->validator->check($input, $country);
        if (! $check->passes()) {
            throw new LocationRefused('Check the coordinates.', $check->errors);
        }
        if ($check->warnings !== [] && ! $input->warningsConfirmed) {
            throw new LocationRefused('Please check the warnings and confirm the location.', ['confirm_warnings' => implode(' ', $check->warnings)]);
        }

        return $check;
    }

    /** @param list<string>|null $contributors */
    private function submit(Identity $maker, SchoolProfile $profile, LocationInput $input, LocationCheck $check, string $source, ?string $tenantId, ?string $reason, ?array $contributors = null): SchoolLocation
    {
        $now = CarbonImmutable::now('UTC');
        $capturedAt = $input->capturedAt !== null && $input->capturedAt->lessThanOrEqualTo($now) ? $input->capturedAt : $now;

        return $this->central(function () use ($maker, $profile, $input, $check, $source, $tenantId, $reason, $contributors, $now, $capturedAt) {
            $locked = SchoolProfile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();
            if (SchoolLocation::query()->where('school_profile_id', $locked->id)->where('status', LocationStatus::Pending)->exists()) {
                throw new LocationRefused('A location for this school is already waiting for verification. It must be verified, rejected or withdrawn first.');
            }
            $location = new SchoolLocation;
            $location->forceFill([
                'school_profile_id' => $locked->id, 'latitude' => $check->latitude, 'longitude' => $check->longitude, 'method' => $input->method,
                'accuracy_m' => $check->accuracyM, 'source' => $source, 'captured_by_domain' => $maker instanceof CentralUser ? 'platform' : 'school',
                'captured_by' => $maker->identityId(), 'captured_by_tenant_id' => $tenantId, 'contributor_ids' => $contributors,
                'captured_at' => $capturedAt, 'submitted_at' => $now, 'offline' => $input->offline, 'status' => LocationStatus::Pending,
                'checks' => $check->warnings === [] ? null : $check->warnings, 'note' => $input->note === null ? null : mb_substr(trim($input->note), 0, 500),
            ])->save();

            $code = $locked->school->code;
            $request = $this->approvals->open($maker, ApprovalOperation::LocationVerification, self::SUBJECT, $location->id,
                $location->approvalPayload($code), $reason ?? ('Location '.($source === 'onboarding' ? 'entered during onboarding' : 'captured').' for school '.$code),
                ttlHours: (int) config('alt.mapping.verification_ttl_days') * 24);
            $location->forceFill(['approval_request_id' => $request->id])->save();

            $before = [$locked->latitude, $locked->longitude, $locked->location_status];
            if ($locked->location_status !== LocationStatus::Verified->value) {
                // Nothing verified yet: the newest capture is what the internal map shows, marked unverified.
                $locked->forceFill(['latitude' => $location->latitude, 'longitude' => $location->longitude, 'location_status' => LocationStatus::Pending->value])->save();
            }
            $this->historyRow($locked, $location, $source === 'school' ? 'correction_proposed' : 'captured', $before[0], $before[1], $location->latitude, $location->longitude,
                $before[2], LocationStatus::Pending->value, $location->captured_by_domain, $maker->identityId(), $reason ?? $input->note);
            $this->audit->record('mapping.location.captured', $location, after: ['school' => $code, 'method' => $input->method->value, 'source' => $source,
                'offline' => $input->offline, 'warnings' => count($check->warnings), 'boundary_check' => $check->boundary], actor: AuditActor::fromUser($maker));
            $this->cache->bump();

            return $location;
        });
    }

    /**
     * Checks done BEFORE the decision transaction, so a refusal and its audit are never rolled back: permission,
     * status, maker-checker (maker and contributors), and an expired request.
     *
     * @return array{0: CentralApprovalRequest, 1: array<string, string>}
     */
    private function beforeDecision(CentralUser $verifier, SchoolLocation $location, string $reason): array
    {
        $this->authority->require($verifier, MapAuthority::VERIFY, 'platform');
        if (mb_strlen(trim($reason)) < 5) {
            throw new LocationRefused('Give a reason of at least 5 characters.', ['reason' => 'Give a reason of at least 5 characters.']);
        }
        if ($location->status !== LocationStatus::Pending) {
            throw new LocationRefused('This location is no longer waiting for verification.');
        }
        if ($this->isMakerOrContributor($verifier, $location)) {
            $this->audit->record('mapping.location.self_verification_refused', $location, reason: $reason, actor: AuditActor::fromUser($verifier));
            $this->alerts->raise('security.self_approval_attempt', ['operation' => ApprovalOperation::LocationVerification->value, 'domain' => 'platform']);

            throw new AuthorizationException('You captured or entered this location, so someone else must verify it.');
        }
        $request = $this->request($location);
        if ($request === null) {
            throw new LocationRefused('This location has no verification request. Ask for it to be captured again.');
        }
        if ($request->status === ApprovalStatus::Expired || ($request->status === ApprovalStatus::Pending && $request->expires_at->isPast())) {
            $this->close($location, LocationStatus::Expired, 'expired', null, 'Not verified in time');

            throw new LocationRefused('This location waited too long and has expired. It must be captured again.');
        }

        return [$request, $location->approvalPayload($location->profile->school->code)];
    }

    private function close(SchoolLocation $location, LocationStatus $status, string $event, ?Identity $actor, string $reason): SchoolLocation
    {
        return $this->central(function () use ($location, $status, $event, $actor, $reason) {
            $profile = SchoolProfile::query()->whereKey($location->school_profile_id)->lockForUpdate()->firstOrFail();
            $fresh = $this->lockPending($location);
            $fresh->forceFill(['status' => $status, 'decided_at' => CarbonImmutable::now('UTC'), 'decision_reason' => $reason])->save();
            $domain = $actor === null ? 'system' : ($actor instanceof CentralUser ? 'platform' : 'school');
            $this->historyRow($profile, $fresh, $event, $profile->latitude, $profile->longitude, $fresh->latitude, $fresh->longitude,
                $profile->location_status, $status->value, $domain, $actor?->identityId(), $reason);
            if ($profile->location_status !== LocationStatus::Verified->value && $profile->latitude === $fresh->latitude && $profile->longitude === $fresh->longitude) {
                // Nothing verified and nothing waiting any more: no coordinates. The status column keeps its Prompt 12
                // meaning ("not verified"; NOT NULL, default pending); the map reports such a school as "none" (no location).
                $profile->forceFill(['latitude' => null, 'longitude' => null, 'location_status' => LocationStatus::Pending->value])->save();
            }
            $this->audit->record('mapping.location.'.$event, $fresh, after: ['school' => $profile->school->code], reason: $reason,
                actor: $actor === null ? AuditActor::system('Mapping') : AuditActor::fromUser($actor));
            $this->cache->bump();

            return $fresh;
        });
    }

    /** Lock the capture and check, under the lock, that it is still waiting: a decision never depends on a stale read. */
    private function lockPending(SchoolLocation $location): SchoolLocation
    {
        $fresh = SchoolLocation::query()->whereKey($location->id)->lockForUpdate()->firstOrFail();
        if ($fresh->status !== LocationStatus::Pending) {
            throw new LocationRefused('This location is no longer waiting for verification.');
        }

        return $fresh;
    }

    private function request(SchoolLocation $location): ?CentralApprovalRequest
    {
        return $location->approval_request_id === null ? null : CentralApprovalRequest::query()->find($location->approval_request_id);
    }

    private function isMaker(Identity $user, SchoolLocation $location): bool
    {
        $domain = $user instanceof CentralUser ? 'platform' : 'school';
        // A school user is the maker only in the school that submitted it: ids are unique per school database, not
        // across schools (TEN-03).
        if ($domain === 'school' && ! ($user instanceof SchoolUser && $location->captured_by_tenant_id !== null
            && $user->schoolTenantId() === $location->captured_by_tenant_id && $this->context->tenantId() === $location->captured_by_tenant_id)) {
            return false;
        }

        return $location->captured_by_domain === $domain && hash_equals($location->captured_by, $user->identityId());
    }

    private function storePhoto(SchoolUser $actor, string $contents, string $extension): string
    {
        $extension = strtolower($extension);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        if (! isset(OnboardingService::PHOTO_TYPES[$extension]) || $mime !== OnboardingService::PHOTO_TYPES[$extension] || strlen($contents) > OnboardingService::PHOTO_MAX_BYTES || $contents === '') {
            throw new LocationRefused('Choose a JPG, PNG or WebP photo of at most 2 MB.', ['photo' => 'Choose a JPG, PNG or WebP photo of at most 2 MB.']);
        }

        // Metadata (EXIF/XMP: device, GPS) is removed before storage; what is stored is what the verifier sees.
        try {
            $contents = app(PhotoSanitizer::class)->clean($contents, $extension);
        } catch (UnreadablePhoto) {
            throw new LocationRefused('This photo could not be read. Choose a JPG, PNG or WebP photo of at most 2 MB.', ['photo' => 'This photo could not be read.']);
        }

        return $this->files->put($contents, new StoredFile('mapping', $extension, MapAuthority::VERIFY, 'platform_admin', 'school_location', null), by: $actor, platformFile: true)->id;
    }

    private function history(SchoolProfile $profile, SchoolLocation $location, string $event, SchoolLocation $from, SchoolLocation $to, string $fromStatus, string $toStatus, Identity $actor, string $reason): void
    {
        $this->historyRow($profile, $location, $event, $from->latitude, $from->longitude, $to->latitude, $to->longitude, $fromStatus, $toStatus,
            $actor instanceof CentralUser ? 'platform' : 'school', $actor->identityId(), $reason);
    }

    private function historyRow(SchoolProfile $profile, SchoolLocation $location, string $event, ?string $fromLat, ?string $fromLon, ?string $toLat, ?string $toLon, ?string $fromStatus, ?string $toStatus, string $actorDomain, ?string $actorId, ?string $reason): void
    {
        (new SchoolLocationHistory)->forceFill([
            'school_profile_id' => $profile->id, 'school_location_id' => $location->id, 'event' => $event,
            'from_latitude' => $fromLat, 'from_longitude' => $fromLon, 'to_latitude' => $toLat, 'to_longitude' => $toLon,
            'from_status' => $fromStatus, 'to_status' => $toStatus, 'actor_domain' => $actorDomain, 'actor_id' => $actorId,
            'reason' => $reason, 'occurred_at' => CarbonImmutable::now('UTC'),
        ])->save();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function central(Closure $work): mixed
    {
        return DB::connection('central')->transaction($work);
    }
}
