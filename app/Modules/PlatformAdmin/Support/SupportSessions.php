<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Support;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Onboarding\Actions\OnboardingRefused;
use App\Modules\Onboarding\Models\SupportSessionRecord;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\PlatformContext;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\SupportSession;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Persisted AfroLandTech support sessions (AUZ-05, §8.4 "View own school's data: Support access only, audited",
 * Prompt 12 task 6, AC4; completes P05-F2). Built on PlatformContext (Prompt 05), which checks support.access, the
 * written reason and the time limit, and writes "started"/"ended"/"expired" to BOTH the platform log and the school's
 * own log. This class keeps the session across requests:
 *
 *  - one open session per person and school; it ends when the person ends it or at expires_at, whichever is first;
 *  - every read inside it re-checks the session and opens only that school, read-only (SupportAccessPolicy, Q-075),
 *    for a single closure; nothing is kept resolved between requests;
 *  - expired sessions are closed by `support:close-expired` (every minute) or at the next use, and the school's log
 *    then shows "support.access_expired".
 */
final class SupportSessions
{
    public function __construct(
        private readonly PlatformContext $platform,
        private readonly TenantDatabaseResolver $resolver,
        private readonly OnboardingAuthority $authority,
    ) {}

    public function start(CentralUser $staff, Tenant $tenant, string $reason, int $minutes): SupportSessionRecord
    {
        $this->authority->require($staff, OnboardingAuthority::SUPPORT);

        // One open session per person and school, even under a double submit (security review nit).
        return Cache::lock('support:start:'.$staff->id.':'.$tenant->id, 30)->block(5, fn () => $this->startLocked($staff, $tenant, $reason, $minutes));
    }

    private function startLocked(CentralUser $staff, Tenant $tenant, string $reason, int $minutes): SupportSessionRecord
    {
        if ($this->open($staff, $tenant) !== null) {
            throw new OnboardingRefused('You already have an open support session for this school. End it before starting another.');
        }

        // Validates the reason and the duration, opens the school, audits both logs, then the school is closed again.
        try {
            $session = $this->platform->actAsSupportForTenant($staff, $tenant, $reason, $minutes);
        } catch (\InvalidArgumentException $e) {
            throw new OnboardingRefused($e->getMessage());
        } finally {
            $this->resolver->deactivate();
        }

        $record = new SupportSessionRecord;
        $record->forceFill(['tenant_id' => $tenant->id, 'staff_id' => $staff->id, 'reason' => $session->reason,
            'started_at' => $session->startedAt, 'expires_at' => $session->expiresAt])->save();

        return $record;
    }

    public function end(CentralUser $staff, SupportSessionRecord $record): void
    {
        if ($record->staff_id !== $staff->id) {
            throw new AuthorizationException('Only the person who started a support session can end it.');
        }

        $this->close($record, $staff);
    }

    /**
     * Runs $work inside the school of an OPEN session of $staff, read-only (ResolutionPurpose::Support, which
     * SupportAccessPolicy recognises). Refused once the session ended or expired, or when the person lost
     * support.access.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function read(CentralUser $staff, SupportSessionRecord $record, Closure $work): mixed
    {
        $fresh = SupportSessionRecord::query()->findOrFail($record->id);
        if ($fresh->staff_id !== $staff->id || ! $this->authority->allows($staff, OnboardingAuthority::SUPPORT)) {
            throw new AuthorizationException('This support session is not yours.');
        }
        if (! $fresh->isOpen()) {
            if ($fresh->ended_at === null) {
                $this->close($fresh, $staff);
            }

            throw new OnboardingRefused('This support session has ended. Start a new one with a reason if you still need access.');
        }

        return $this->resolver->run($fresh->tenant()->firstOrFail(), ResolutionPurpose::Support, $work);
    }

    public function open(CentralUser $staff, Tenant $tenant): ?SupportSessionRecord
    {
        $record = SupportSessionRecord::query()->where('staff_id', $staff->id)->where('tenant_id', $tenant->id)->whereNull('ended_at')->latest('started_at')->first();
        if ($record !== null && ! $record->isOpen()) {
            $this->close($record, $staff);

            return null;
        }

        return $record;
    }

    /** Closes every session past its end time (scheduled). @return int sessions closed */
    public function closeExpired(): int
    {
        $closed = 0;
        SupportSessionRecord::query()->whereNull('ended_at')->where('expires_at', '<=', CarbonImmutable::now('UTC'))->with('staff')->each(function (SupportSessionRecord $record) use (&$closed) {
            $this->close($record, $record->staff);
            $closed++;
        });

        return $closed;
    }

    private function close(SupportSessionRecord $record, CentralUser $staff): void
    {
        $claimed = DB::connection('central')->table('support_sessions')->where('id', $record->id)->whereNull('ended_at')->update([
            'ended_at' => CarbonImmutable::now('UTC'),
            'end_reason' => $record->expires_at->isPast() ? 'expired' : 'ended',
            'updated_at' => CarbonImmutable::now('UTC'),
        ]);
        if ($claimed !== 1) {
            return; // already closed by another request or the scheduler
        }

        $tenant = $record->tenant()->firstOrFail();
        $session = new SupportSession($tenant->key, $staff->id, $record->reason, $record->started_at, $record->expires_at);
        if ($session->expiresAt->isPast()) {
            $this->platform->endSupport($staff, $session); // writes "expired" to both logs in a fresh short context

            return;
        }

        // Still within its time: reopen the school so "ended" is written to the school's log too.
        $this->resolver->activate($tenant, ResolutionPurpose::Support, $session->expiresAt);
        $this->platform->endSupport($staff, $session);
    }
}
