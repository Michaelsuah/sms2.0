<?php

use App\Modules\Authorization\Http\Middleware\EnsureDomain;
use App\Modules\Monitoring\Http\Middleware\RecordRequestMetrics;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use App\Support\Errors\FriendlyErrors;
use App\Support\Http\AssignRequestId;
use App\Support\Idempotency\RequireIdempotencyKey;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Prompt 04: every request gets a server-generated ID first, so all later log lines carry it.
        $middleware->prepend(AssignRequestId::class);
        // Prompt 11 (ADR 0015, §19.2.4): response time and error-rate counters, written after the response is sent.
        $middleware->append(RecordRequestMetrics::class);
        $middleware->alias([
            'idempotent' => RequireIdempotencyKey::class,
            // Prompt 05 (TEN-03): resolves the user's school; "tenant", "tenant:subscription", "tenant:optional".
            'tenant' => ResolveTenant::class,
        ]);
        // The school must be resolved before route model binding queries a school model, and after the session and
        // authentication (which run earlier in the priority list).
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveTenant::class);
        // Prompt 07 (§16.3, D-03): the domain check runs before authentication, so a session of another domain gets 403
        // on every route of this domain instead of a redirect to its sign-in page (it needs the session, which starts
        // earlier in the priority list).
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsureDomain::class);
        // Prompt 06 (ADR 0009): a signed-out visitor is sent to the sign-in page of the domain they tried to reach.
        $middleware->redirectGuestsTo(fn (Request $request) => match (true) {
            $request->is('platform', 'platform/*') => route('platform.login'),
            $request->is('governance', 'governance/*') => route('governance.login'),
            default => route('school.login'),
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Friendly errors with a reference number; problem+json for APIs (SEC-08, SEC-09).
        FriendlyErrors::configure($exceptions);
    })->create();
