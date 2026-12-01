<?php

declare(strict_types=1);

namespace App\Support\Errors;

use App\Support\Http\AssignRequestId;
use App\Support\Http\RequestContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Exception handling (Prompt 04 task 6, SEC-08, SEC-09, §18.5, §30.3).
 *
 * - Every reported exception gets a reference number, written to the log with the request ID.
 * - Users get a plain-language page (or problem+json for APIs) with that reference. Never a stack trace, class
 *   name, SQL or file path — whatever APP_DEBUG says for JSON, and for HTML whenever APP_DEBUG is false.
 * - Livewire requests receive the same friendly page; since Prompt 09 the browser shows a plain-language toast
 *   instead of Livewire's error dialog, with the reference number for server errors (resources/js/ui/index.js).
 */
final class FriendlyErrors
{
    public static function configure(Exceptions $exceptions): void
    {
        // 5xx HTTP exceptions (abort(500), maintenance 503) are reported too, so every reference shown is in the log.
        // Laravel ignores all HttpExceptions by default; 4xx stay unreported.
        $exceptions->stopIgnoring(HttpException::class);
        $exceptions->dontReportWhen(fn (Throwable $e): bool => $e instanceof HttpExceptionInterface && $e->getStatusCode() < 500);

        // Added to the log entry of every reported exception.
        $exceptions->context(fn (Throwable $e): array => [
            'error_reference' => app(ErrorReferences::class)->for($e),
            'request_id' => app(RequestContext::class)->requestId(),
        ]);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request): ?Response {
            $json = $request->is('api/*') || $request->expectsJson();

            if ($json) {
                return self::problem($e);
            }

            if (self::isServerError($e) && ! config('app.debug')) {
                // A reference is shown only when the exception is written to the log, so support can find it.
                $reference = self::isReported($e) ? app(ErrorReferences::class)->for($e) : null;

                return response()->view('errors.500', ['reference' => $reference], 500)
                    ->header(AssignRequestId::HEADER, app(RequestContext::class)->requestId());
            }

            return null;
        });
    }

    private static function problem(Throwable $e): Response
    {
        $requestId = ['request_id' => app(RequestContext::class)->requestId()];

        return match (true) {
            $e instanceof ValidationException => Problem::response(422, 'Some information needs correcting', 'Check the highlighted fields and try again.', ['errors' => $e->errors()] + $requestId),
            $e instanceof AuthenticationException => Problem::response(401, 'Sign in required', extensions: $requestId),
            $e instanceof AuthorizationException => Problem::response(403, 'Not allowed', 'You do not have permission to do this.', $requestId),
            $e instanceof ModelNotFoundException => Problem::response(404, 'Not found', extensions: $requestId),
            $e instanceof TokenMismatchException => Problem::response(419, 'Page expired', 'Reload the page and try again.', $requestId),
            $e instanceof HttpExceptionInterface && $e->getStatusCode() < 500 => Problem::response($e->getStatusCode(), self::titleFor($e->getStatusCode()), extensions: $requestId, headers: self::safeHeaders($e)),
            default => self::serverProblem($e, $requestId),
        };
    }

    /** @param array<string, string> $requestId */
    private static function serverProblem(Throwable $e, array $requestId): Response
    {
        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

        if (! self::isReported($e)) {
            return Problem::response($status, $status === 503 ? 'Temporarily unavailable' : 'Something went wrong', 'Please try again shortly.', $requestId);
        }

        return Problem::response(
            $status,
            $status === 503 ? 'Temporarily unavailable' : 'Something went wrong',
            'The problem has been recorded. If it continues, contact support and quote the reference number.',
            ['reference' => app(ErrorReferences::class)->for($e)] + $requestId,
        );
    }

    private static function isReported(Throwable $e): bool
    {
        $handler = app(ExceptionHandler::class);

        return $handler->shouldReport($e);
    }

    private static function isServerError(Throwable $e): bool
    {
        // Other 5xx statuses (503 maintenance) keep their own friendly page without a reference.
        if ($e instanceof HttpExceptionInterface) {
            return $e->getStatusCode() === 500;
        }

        return ! ($e instanceof ValidationException
            || $e instanceof AuthenticationException
            || $e instanceof AuthorizationException
            || $e instanceof ModelNotFoundException
            || $e instanceof TokenMismatchException);
    }

    private static function titleFor(int $status): string
    {
        return match ($status) {
            400 => 'Bad request',
            401 => 'Sign in required',
            403 => 'Not allowed',
            404 => 'Not found',
            405 => 'Not allowed',
            409 => 'Conflict',
            413 => 'Too large',
            419 => 'Page expired',
            422 => 'Some information needs correcting',
            429 => 'Too many attempts',
            default => 'Request could not be completed',
        };
    }

    /** @return array<string, string> */
    private static function safeHeaders(HttpExceptionInterface $e): array
    {
        return array_filter(
            array_map(fn ($value) => is_array($value) ? implode(', ', $value) : (string) $value, $e->getHeaders()),
            fn (string $name) => in_array(strtolower($name), ['retry-after', 'allow', 'www-authenticate'], true),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
