<?php

declare(strict_types=1);

use App\Modules\Dashboard\Http\DashboardController;
use App\Modules\Identity\Http\Controllers\AccountController;
use App\Modules\Identity\Livewire\Activate;
use App\Modules\Identity\Livewire\ConfirmIdentity;
use App\Modules\Identity\Livewire\ForgotPassword;
use App\Modules\Identity\Livewire\Login;
use App\Modules\Identity\Livewire\MfaChallenge;
use App\Modules\Identity\Livewire\MfaEnrol;
use App\Modules\Identity\Livewire\ResetPassword;
use App\Modules\Identity\Support\AuthGuard;
use Illuminate\Support\Facades\Route;

/*
| Identity routes (Prompt 06, ADR 0009, §16.3). One route group per domain and guard:
|   /platform/*      platform guard (central)
|   /governance/*    governance guard (central)
|   /school/*        school staff guard (tenant); students under /school/student/*, parents under /school/parent/*
|   / and /verify/*  public (no guard; /verify/* arrives with Prompt 27)
|
| Every signed-in route runs, in order: auth:<guard> → tenant (school guards) → identity.session → identity.device →
| identity.mfa. Only sign-in, password reset, MFA enrolment/challenge and sign-out skip identity.mfa
| (tests/Feature/Identity/RouteProtectionTest.php enforces this).
|
| Prompt 07 (§16.3, D-03, ADR 0010): every route of a domain, sign-in pages included, starts with authz.domain:<domain>,
| which refuses (403) a browser signed in to another domain. Routes that act on behalf of a permission add
| authz.permission:<guard>,<key>. tests/Authorization/matrix.php lists every route with its expected status per role.
*/

$signedIn = function (AuthGuard $guard, string $tenantMode): array {
    $chain = ['auth:'.$guard->value];

    if (! $guard->isCentral()) {
        $chain[] = $tenantMode;
    }

    return [...$chain, 'identity.session:'.$guard->value, 'identity.device:'.$guard->value];
};

Route::middleware('web')->group(function () use ($signedIn) {
    // Sign-in and password reset pages: one per domain; the school page serves staff, students and parents.
    foreach ([AuthGuard::Platform, AuthGuard::Governance, AuthGuard::School] as $side) {
        Route::prefix($side->value)->name($side->value.'.')->middleware('authz.domain:'.$side->domain())->group(function () use ($side) {
            Route::livewire('/login', Login::class)->defaults('side', $side->value)->name('login');
            Route::livewire('/forgot-password', ForgotPassword::class)->defaults('side', $side->value)->name('password.request');

            // Prompt 12 (D6-5): single-use activation links for invited and factor-reset accounts.
            if ($side->isCentral()) {
                Route::livewire('/activate/{token}', Activate::class)->defaults('side', $side->value)
                    ->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:activation')->name('activate');
            } else {
                Route::livewire('/activate/{school}/{token}', Activate::class)->defaults('side', $side->value)
                    ->where(['school' => '[A-Za-z0-9-]{1,8}', 'token' => '[A-Za-z0-9]{48}'])->middleware('throttle:activation')->name('activate');
            }

            if ($side->isCentral()) {
                Route::livewire('/reset-password/{token}', ResetPassword::class)->defaults('side', $side->value)
                    ->where('token', '[A-Za-z0-9]{48}')->name('password.reset');
            } else {
                Route::livewire('/reset-password/{school}/{token}', ResetPassword::class)->defaults('side', $side->value)
                    ->where(['school' => '[A-Za-z0-9-]{1,8}', 'token' => '[A-Za-z0-9]{48}'])->name('password.reset');
            }
        });
    }

    foreach (AuthGuard::cases() as $guard) {
        $g = $guard->value;
        // Identity pages stay reachable for a Suspended school (subscription-only access, §13.5) and, from Prompt 13, for
        // STAFF of an Archived one (restricted offboarding page: notices and the export offered at the final warning,
        // §9.10.5). Students and parents keep the subscription-only gate (architecture review A-3).
        $identity = $signedIn($guard, $guard === AuthGuard::School ? 'tenant:offboarding' : 'tenant:subscription');
        $normal = $signedIn($guard, 'tenant');

        Route::prefix($guard->prefix())->name($g.'.')->middleware('authz.domain:'.$guard->domain())->group(function () use ($g, $guard, $identity, $normal) {
            Route::middleware($identity)->group(function () use ($g) {
                Route::livewire('/mfa/enrol', MfaEnrol::class)->defaults('guard', $g)->name('mfa.enrol');
                Route::livewire('/mfa/challenge', MfaChallenge::class)->defaults('guard', $g)->name('mfa.challenge');
                Route::post('/logout', [AccountController::class, 'logout'])->defaults('guard', $g)->name('logout');
            });

            Route::middleware([...$identity, 'identity.mfa:'.$g])->group(function () use ($g) {
                Route::livewire('/confirm', ConfirmIdentity::class)->defaults('guard', $g)->name('confirm');
                Route::get('/sessions', [AccountController::class, 'sessions'])->defaults('guard', $g)->name('sessions');
                Route::post('/sessions/others', [AccountController::class, 'logoutOthers'])->defaults('guard', $g)
                    ->middleware('identity.recent:'.$g)->name('sessions.others');
            });

            Route::middleware([...$normal, 'identity.mfa:'.$g])->group(function () use ($g, $guard) {
                Route::get('/', DashboardController::class)->defaults('guard', $g)->name('home');

                // Administrator actions on other accounts of the same domain (AC2). Not for students or parents.
                if ($guard !== AuthGuard::Student && $guard !== AuthGuard::Parent) {
                    Route::post('/identity/users/{user}/{action}', [AccountController::class, 'administer'])
                        ->defaults('guard', $g)
                        ->where(['user' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}', 'action' => 'mfa-reset|suspend|reinstate'])
                        ->middleware(['identity.recent:'.$g, 'authz.permission:'.$g.',identity.administer', 'throttle:30,1'])
                        ->name('identity.administer');
                }

                // §16.3: the Principal's explicit, audited domain switch.
                if ($guard === AuthGuard::School || $guard === AuthGuard::Governance) {
                    Route::post('/switch-domain', [AccountController::class, 'switchDomain'])->defaults('guard', $g)
                        ->middleware('identity.recent:'.$g)->name('switch-domain');
                }
            });
        });
    }
});
