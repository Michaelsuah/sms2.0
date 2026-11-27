<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

use App\Support\Errors\Problem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware "idempotent" for API routes that change data (IR-03, §14.3).
 *
 * Unsafe methods must send an Idempotency-Key header (8–255 visible ASCII characters). Keys are scoped to the
 * authenticated user and the route, so one user's key can never replay another user's response. A repeat of the
 * same request returns the stored response with "Idempotent-Replayed: true"; the same key with a different body
 * returns 409. Server errors and 401/403/408/409/419/423/429 are not stored, so the client can retry. Put this
 * middleware after authentication and throttling. A replay goes only to the same user on the same route.
 */
final class RequireIdempotencyKey
{
    public const HEADER = 'Idempotency-Key';

    /** @var list<int> */
    private const NOT_STORED = [401, 403, 408, 409, 419, 423, 429];

    public function __construct(private readonly IdempotencyStore $store) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $user = $request->user();
        if ($user === null) {
            return Problem::response(401, 'Sign in required');
        }

        $key = (string) $request->header(self::HEADER, '');
        if (preg_match('/^[\x21-\x7E]{8,255}$/', $key) !== 1) {
            return Problem::response(400, 'Idempotency-Key header required', 'Send a unique Idempotency-Key header of 8 to 255 visible characters with this request.');
        }

        $route = $request->route()?->uri() ?? $request->path();
        // The user's class is part of the scope, so two kinds of account with the same ID never share keys.
        $scope = 'http:'.$user::class.':'.$user->getAuthIdentifier().':'.$request->method().' '.$route;
        $hash = self::requestHash($request);

        $attempt = $this->store->begin($scope, $key, $hash);

        return match ($attempt->outcome) {
            Outcome::Replay => $this->replay($attempt->record),
            Outcome::Conflict => Problem::response(409, 'Idempotency key reused', 'This Idempotency-Key was already used for a different request.'),
            Outcome::InProgress => Problem::response(409, 'Request still in progress', 'A request with this Idempotency-Key is still being processed. Try again shortly.', headers: ['Retry-After' => '5']),
            Outcome::Acquired => $this->run($request, $next, $attempt),
        };
    }

    /** Method, full URI including the query string, content type and body: any difference is a different request. */
    public static function requestHash(Request $request): string
    {
        return hash('sha256', implode("\n", [
            $request->method(),
            $request->getRequestUri(),
            (string) $request->headers->get('Content-Type', ''),
            $request->getContent(),
        ]));
    }

    private function run(Request $request, Closure $next, Attempt $attempt): Response
    {
        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $this->store->release($attempt->record);
            throw $e;
        }

        // Server errors and answers that depend on the moment (sign-in, permission, throttling, locks, conflicts)
        // are not stored, so a retry with the same key is evaluated again.
        if ($response->getStatusCode() >= 500 || in_array($response->getStatusCode(), self::NOT_STORED, true)) {
            $this->store->release($attempt->record);

            return $response;
        }

        $headers = array_filter([
            'Content-Type' => $response->headers->get('Content-Type'),
            'Location' => $response->headers->get('Location'),
        ]);
        $this->store->complete($attempt->record, $response->getStatusCode(), $headers, (string) $response->getContent());

        return $response;
    }

    private function replay(IdempotencyKey|TenantIdempotencyKey $record): Response
    {
        return response((string) $record->response_body, (int) $record->response_status, ($record->response_headers ?? []) + ['Idempotent-Replayed' => 'true']);
    }
}
