<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Integrations\Push\PushEndpoints;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Tenancy\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Stores and removes a school user's browser push subscription (Prompt 18 task 2; delivery completes with the PWA in
 * Prompt 30). The subscription belongs to the signed-in user of the resolved school; the endpoint and keys are
 * encrypted at rest; an endpoint is found by a keyed hash, never by its value. Session, CSRF and throttle apply.
 */
final class PushSubscriptionController
{
    public function store(Request $request, TenantContext $context): Response
    {
        $user = $this->user($request, $context);
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2048', 'url:https', function (string $attribute, mixed $value, \Closure $fail) {
                if (! PushEndpoints::allowed((string) $value)) {
                    $fail('This push endpoint is not a supported browser push service.');
                }
            }],
            'keys.p256dh' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
            'keys.auth' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
        ]);
        $hash = self::hash((string) $data['endpoint']);
        $subscription = PushSubscription::query()->where('endpoint_hash', $hash)->first() ?? (new PushSubscription)->forceFill(['endpoint_hash' => $hash]);
        $subscription->forceFill(['user_id' => $user->id, 'endpoint_encrypted' => $data['endpoint'], 'public_key_encrypted' => $data['keys']['p256dh'],
            'auth_token_encrypted' => $data['keys']['auth'], 'revoked_at' => null])->save();

        return response()->noContent();
    }

    public function destroy(Request $request, TenantContext $context): Response
    {
        $user = $this->user($request, $context);
        $endpoint = (string) $request->input('endpoint', '');
        if ($endpoint !== '' && mb_strlen($endpoint) <= 2048) {
            PushSubscription::query()->where('endpoint_hash', self::hash($endpoint))->where('user_id', $user->id)->whereNull('revoked_at')
                ->update(['revoked_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now()]);
        }

        return response()->noContent();
    }

    public static function hash(string $endpoint): string
    {
        return hash_hmac('sha256', 'push-endpoint|'.$endpoint, (string) config('app.key'));
    }

    private function user(Request $request, TenantContext $context): SchoolUser
    {
        $user = $request->user('school');
        abort_unless($user instanceof SchoolUser && ! $user->isSuspended() && $user->schoolTenantId() !== null && $user->schoolTenantId() === $context->tenantId(), 403);

        return $user;
    }
}
