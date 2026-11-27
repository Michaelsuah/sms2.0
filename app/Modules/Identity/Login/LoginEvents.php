<?php

declare(strict_types=1);

namespace App\Modules\Identity\Login;

use App\Modules\Identity\Models\CentralLoginEvent;
use App\Modules\Identity\Models\LoginEvent;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Identity\Support\Keyed;
use App\Modules\Identity\Support\UserAgentSummary;
use App\Modules\Tenancy\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Login history (AUT-01, §18.3): every sign-in outcome, in the database that owns the identity. School events go to
 * the resolved school's login_events; a school sign-in whose school could not be resolved (unknown code) goes to
 * the central log without any identifier. IP addresses are stored only as keyed hashes (Q-078).
 */
final class LoginEvents
{
    public const SUCCEEDED = 'succeeded';

    public const PASSWORD_ACCEPTED = 'password_accepted';

    public const MFA_SUCCEEDED = 'mfa_succeeded';

    public const MFA_FAILED = 'mfa_failed';

    public const RECOVERY_CODE_USED = 'recovery_code_used';

    public const FAILED = 'failed';

    public const THROTTLED = 'throttled';

    public const LOCKED = 'locked';

    public const SUSPENDED = 'suspended';

    public const DEVICE_REFUSED = 'device_refused';

    public const LOGGED_OUT = 'logged_out';

    public const SESSION_EXPIRED = 'session_expired';

    public const PASSWORD_RESET = 'password_reset';

    public const DOMAIN_SWITCHED = 'domain_switched';

    public function __construct(private readonly TenantContext $context) {}

    public function record(AuthGuard $guard, ?string $userId, string $outcome, ?Request $request, ?string $installationId = null): void
    {
        $values = [
            'occurred_at' => CarbonImmutable::now('UTC'),
            'domain' => $guard->domain(),
            'user_id' => $userId,
            'outcome' => $outcome,
            'ip_hash' => Keyed::ip($request?->ip()),
            'user_agent_summary' => $request === null ? null : UserAgentSummary::parse($request->userAgent())->label(),
            'installation_id' => $installationId,
        ];

        if (! $guard->isCentral() && $this->context->raw() !== null) {
            LoginEvent::query()->create($values);

            return;
        }

        // Central identity, or a school sign-in whose school was never resolved: no user can be named.
        CentralLoginEvent::query()->create($guard->isCentral() ? $values : [...$values, 'user_id' => null]);
    }
}
