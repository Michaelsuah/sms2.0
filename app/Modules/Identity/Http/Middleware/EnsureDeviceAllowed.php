<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Devices\DeviceRegistry;
use App\Modules\Identity\Login\LoginEvents;
use App\Modules\Identity\Login\SignOut;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\DeviceStatus;
use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Sessions\RequestSession;
use App\Modules\Identity\Support\AuthGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Device enforcement (§14.6.3, AUT-04, AC4). Alias "identity.device:<guard>". A Blocked or Revoked device is
 * rejected at its next server contact: the session is signed out, the response tells the client to clear locally
 * cached school data (and, when revoked, its installation ID), and the user sees a plain-language message. The
 * user's other devices are unaffected. Active devices have their activity counters updated.
 */
final class EnsureDeviceAllowed
{
    public const STATUS_HEADER = 'X-Alt-Device-Status';

    public function __construct(private readonly DeviceRegistry $devices, private readonly SignOut $signOut) {}

    public function handle(Request $request, Closure $next, string $guard): Response
    {
        $guard = AuthGuard::from($guard);
        $user = auth($guard->value)->user();

        if (! $user instanceof Identity) {
            return $next($request);
        }

        $id = AuthSession::for(RequestSession::of($request))->get($guard, 'device_id');
        $device = is_string($id) ? Device::query()->find($id) : null;

        if ($device !== null && $device->user_ref === $user->opaqueRef() && $device->status->allowsAccess()) {
            $this->devices->touch($device);

            return $next($request);
        }

        $status = $device === null ? DeviceStatus::Revoked : $device->status;
        $this->signOut->run($request, $guard, 'device_'.$status->value, LoginEvents::DEVICE_REFUSED);

        $response = Refuse::isPageRequest($request)
            ? response()->view('identity::device-refused', ['status' => $status->value, 'loginUrl' => route($guard->loginRoute())], 403)
            : response()->json(['message' => 'This device can no longer be used with this account.', 'device_status' => $status->value], 403);
        $response->headers->set(self::STATUS_HEADER, $status->value);

        return $response;
    }
}
