<?php

declare(strict_types=1);

namespace App\Support\Errors;

use Illuminate\Http\JsonResponse;

/**
 * RFC 9457 problem details (application/problem+json) without internals (§18.5 "no internal identifiers or stack
 * traces in responses", SEC-08).
 */
final class Problem
{
    /**
     * @param  array<string, mixed>  $extensions
     * @param  array<string, string>  $headers
     */
    public static function response(int $status, string $title, ?string $detail = null, array $extensions = [], array $headers = []): JsonResponse
    {
        $body = ['type' => 'about:blank', 'title' => $title, 'status' => $status];

        if ($detail !== null) {
            $body['detail'] = $detail;
        }

        return new JsonResponse($body + $extensions, $status, ['Content-Type' => 'application/problem+json'] + $headers);
    }
}
