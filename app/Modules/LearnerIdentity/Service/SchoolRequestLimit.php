<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Service;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\LearnerIdentity\Ids\LearnerIdentityRefused;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A per-user limit on what a school sends to the central registry besides identity checks: correction and duplicate
 * requests, external identifiers (review S16-4). Each answer says yes or no about a learner, so they are limited like
 * the checks themselves. The number is an implementation recommendation (config), not a product rule.
 */
final class SchoolRequestLimit
{
    public static function hit(Identity $actor, string $tenantId, AuditLogger $audit): void
    {
        $key = 'lid-school-request:'.$tenantId.':'.$actor->identityId();
        $limit = (int) config('alt.learner_identity.school_requests_per_user_per_hour', 30);
        if (! RateLimiter::attempt($key, $limit, fn () => true, 3600)) {
            $audit->record('learner_identity.school_request_rate_limited', AuditSubject::of('tenant', $tenantId), domain: AuditDomain::Platform,
                actor: AuditActor::fromUser($actor));

            throw new LearnerIdentityRefused('Too many requests in a short time. Wait a while and try again.');
        }
    }
}
