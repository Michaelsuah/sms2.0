<?php

declare(strict_types=1);

namespace App\Modules\Identity\Sessions;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Support\Keyed;
use App\Modules\Identity\Support\UserAgentSummary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The session list of AUT-03 (§18.3 "log out other active sessions"). One row per signed-in session, in the database
 * that owns the identity (central for platform and governance, the school's own database for school users). The
 * row works with any session store, and ending it signs that session out at its next request.
 */
final class SessionTracker
{
    public function start(Identity $user, Request $request, ?string $deviceId, CarbonImmutable $expiresAt): Model
    {
        $now = CarbonImmutable::now('UTC');

        return $user->userSessions()->create([
            'device_id' => $deviceId,
            'ip_hash' => Keyed::ip($request->ip()),
            'user_agent_summary' => UserAgentSummary::parse($request->userAgent())->label(),
            'started_at' => $now,
            'last_activity_at' => $now,
            'expires_at' => $expiresAt,
        ]);
    }

    public function find(Identity $user, ?string $id): ?Model
    {
        return $id === null ? null : $user->userSessions()->find($id);
    }

    public function touch(Model $session): void
    {
        $session->forceFill(['last_activity_at' => CarbonImmutable::now('UTC')])->save();
    }

    public function end(Model $session, string $reason): void
    {
        if ($session->getAttribute('ended_at') === null) {
            $session->forceFill(['ended_at' => CarbonImmutable::now('UTC'), 'end_reason' => $reason])->save();
        }
    }

    /** Ends every other open session of the user. Returns how many were ended. */
    public function endOthers(Identity $user, ?string $keepId, string $reason): int
    {
        return $user->userSessions()
            ->whereNull('ended_at')
            ->when($keepId !== null, fn ($q) => $q->whereKeyNot($keepId))
            ->update(['ended_at' => CarbonImmutable::now('UTC'), 'end_reason' => $reason]);
    }

    public function endAll(Identity $user, string $reason): int
    {
        return $this->endOthers($user, null, $reason);
    }

    /** @return Collection<int, Model> */
    public function open(Identity $user): Collection
    {
        return $user->userSessions()
            ->whereNull('ended_at')
            ->where('expires_at', '>', CarbonImmutable::now('UTC'))
            ->orderByDesc('last_activity_at')
            ->get();
    }
}
