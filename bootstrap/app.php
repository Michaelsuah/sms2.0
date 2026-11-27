<?php

use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use App\Support\Errors\FriendlyErrors;
use App\Support\Http\AssignRequestId;
use App\Support\Idempotency\RequireIdempotencyKey;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Prompt 04: every request gets a server-generated ID first, so all later log lines carry it.
        $middleware->prepend(AssignRequestId::class);
        $middleware->alias([
            'idempotent' => RequireIdempotencyKey::class,
            // Prompt 05 (TEN-03): resolves the user's school; "tenant", "tenant:subscription", "tenant:optional".
            'tenant' => ResolveTenant::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Friendly errors with a reference number; problem+json for APIs (SEC-08, SEC-09).
        FriendlyErrors::configure($exceptions);
    })->create();
