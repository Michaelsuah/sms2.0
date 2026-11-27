<?php

declare(strict_types=1);

namespace App\Modules\Identity\Sessions;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;

/** The session of a request: the request's own store, or the application's store when none is attached. */
final class RequestSession
{
    public static function of(Request $request): Session
    {
        if (! $request->hasSession()) {
            $request->setLaravelSession(app('session')->driver());
        }

        return $request->session();
    }
}
