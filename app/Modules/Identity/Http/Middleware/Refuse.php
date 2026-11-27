<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** How the identity middleware refuses: pages are redirected with a plain message; API and Livewire calls get JSON. */
final class Refuse
{
    public static function isPageRequest(Request $request): bool
    {
        return $request->isMethod('GET') && ! $request->expectsJson() && ! $request->hasHeader('X-Livewire');
    }

    public static function to(Request $request, string $url, string $message, int $status): Response
    {
        if (self::isPageRequest($request)) {
            return redirect()->to($url)->with('status', $message);
        }

        return response()->json(['message' => $message, 'redirect' => $url], $status);
    }
}
