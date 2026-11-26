<?php

declare(strict_types=1);

namespace App\Support\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request a server-generated ID (Prompt 04 task 9), shares it with every log line and returns it in
 * the X-Request-Id response header. A client-supplied X-Request-Id is ignored, so it cannot inject log content.
 */
final class AssignRequestId
{
    public const HEADER = 'X-Request-Id';

    public function __construct(private readonly RequestContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $id = $this->context->requestId();
        Log::shareContext(['request_id' => $id]);

        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        return $response;
    }
}
