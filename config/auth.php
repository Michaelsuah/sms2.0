<?php

declare(strict_types=1);

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;

/*
| Authentication guards (Prompt 06, ADR 0009, §16.3 authorization domains).
|
| One session guard per domain. Platform and governance identities live in the central database (central_users,
| filtered by domain); school identities live in each school's own database and are loaded by the "school" provider
| only for the school bound to the session (TEN-03). Staff, students and parents each have their own guard.
| Public services (/, /verify/*) have no guard. There is no "remember me" on any guard (ADR 0009 A6).
*/

return [

    'defaults' => [
        // The default guard loads nobody (security review S-5): every route names its guard ('auth:<guard>').
        'guard' => 'web',
        'passwords' => null,
    ],

    'guards' => [
        'platform' => ['driver' => 'session', 'provider' => 'platform_users'],
        'governance' => ['driver' => 'session', 'provider' => 'governance_users'],
        'school' => ['driver' => 'session', 'provider' => 'school_staff'],
        'student' => ['driver' => 'session', 'provider' => 'school_students'],
        'parent' => ['driver' => 'session', 'provider' => 'school_parents'],
        // Laravel merges its default "web" guard and "users" provider into this file. Both are overridden to load
        // nobody, so no code path can authenticate outside the five guards above (fail closed).
        'web' => ['driver' => 'session', 'provider' => 'users'],
    ],

    'providers' => [
        'platform_users' => ['driver' => 'central', 'model' => CentralUser::class, 'domain' => 'platform'],
        'governance_users' => ['driver' => 'central', 'model' => CentralUser::class, 'domain' => 'governance'],
        'school_staff' => ['driver' => 'school', 'model' => SchoolUser::class, 'user_type' => 'staff'],
        'school_students' => ['driver' => 'school', 'model' => SchoolUser::class, 'user_type' => 'student'],
        'school_parents' => ['driver' => 'school', 'model' => SchoolUser::class, 'user_type' => 'parent'],
        'users' => ['driver' => 'central', 'model' => CentralUser::class, 'domain' => 'none'],
    ],

    // Password resets use the Identity module's own single-use tokens (PasswordResets), not Laravel's broker,
    // because school identities live in many databases and may reset by SMS.
    'passwords' => [],

    'password_timeout' => 600,

];
