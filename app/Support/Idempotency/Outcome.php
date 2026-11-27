<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

/** What the store decided for a (scope, key, request hash). */
enum Outcome
{
    /** First use: the caller does the work and then calls complete() or release(). */
    case Acquired;
    /** Same key, same request, finished before: return the stored result. */
    case Replay;
    /** Same key, different request: refuse (HTTP 409). */
    case Conflict;
    /** Same key, same request, still running: refuse for now (HTTP 409). */
    case InProgress;
}
