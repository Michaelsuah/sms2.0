<?php

declare(strict_types=1);

use App\Modules\Identity\Livewire\ConfirmIdentity;
use App\Modules\Identity\Livewire\ForgotPassword;
use App\Modules\Identity\Livewire\ResetPassword;
use App\Modules\Identity\Login\Authenticator;
use App\Modules\Identity\Login\LoginEvents;
use App\Modules\Identity\Models\CentralLoginEvent;
use App\Modules\Identity\Models\LoginEvent;
use App\Modules\Identity\Passwords\PasswordPolicy;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Security\SecurityAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Identity\RecordingMessenger;

// AC3 (§18.3, §18.5, AUT-01, AUT-03, SEC-03): lockout and progressive delay, enumeration-safe messages, password
// reset (single use, 30-minute expiry, identical responses), password policy, idle and absolute session timeouts
// (shorter for privileged identities), "sign out other sessions", re-authentication and cookie flags.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->messages = RecordingMessenger::install();
    $this->alerts = new class implements SecurityAlerts
    {
        /** @var list<array{0: string, 1: array<string, mixed>}> */
        public array $raised = [];

        public function raise(string $type, array $context = []): void
        {
            $this->raised[] = [$type, $context];
        }
    };
    app()->instance(SecurityAlerts::class, $this->alerts);
    $this->withoutDefer();
});

function errorOf($component): string
{
    return (string) ($component->errors()->first('form'));
}

// --- Lockout and progressive delay -------------------------------------------------------------------------------

test('AC3: after 3 failures each further attempt must wait a doubling delay', function () {
    $user = Identities::central('platform');

    foreach (range(1, 3) as $_) {
        expect(errorOf(Identities::attempt(AuthGuard::Platform, $user->email, 'wrong-password-1')))->toBe(Authenticator::GENERIC_FAILURE);
    }

    // Immediately after the third failure, even the right password is refused until the delay has passed.
    expect(errorOf(Identities::attempt(AuthGuard::Platform, $user->email, Identities::PASSWORD)))->toContain('Please wait');
    $this->travel(3)->seconds();
    expect(errorOf(Identities::attempt(AuthGuard::Platform, $user->email, 'wrong-password-1')))->toBe(Authenticator::GENERIC_FAILURE);
    $this->travel(3)->seconds();
    expect(errorOf(Identities::attempt(AuthGuard::Platform, $user->email, Identities::PASSWORD)))->toContain('Please wait');
    $this->travel(2)->seconds();
    Identities::attempt(AuthGuard::Platform, $user->email, Identities::PASSWORD)->assertHasNoErrors();
});

test('AC3: 5 failures lock the account for 15 minutes and raise an alert; it opens again afterwards', function () {
    $user = Identities::central('platform');

    foreach (range(1, 5) as $_) {
        Identities::attempt(AuthGuard::Platform, $user->email, 'wrong-password-1');
        $this->travel(61)->seconds();
    }

    expect(errorOf(Identities::attempt(AuthGuard::Platform, $user->email, Identities::PASSWORD)))->toContain('wait')
        ->and($this->alerts->raised)->toContain(['login_lockout', ['scope' => 'account', 'domain' => 'platform', 'failures' => 5]])
        ->and(CentralLoginEvent::query()->where('outcome', LoginEvents::LOCKED)->count())->toBe(1);

    $this->travel(15)->minutes();
    Identities::attempt(AuthGuard::Platform, $user->email, Identities::PASSWORD)->assertHasNoErrors();
});

test('AC3: 20 failures from one IP address lock that address across accounts', function () {
    foreach (range(1, 20) as $i) {
        Identities::attempt(AuthGuard::Platform, "nobody{$i}@example.test", 'wrong-password-1');
    }
    $user = Identities::central('platform');

    expect(errorOf(Identities::attempt(AuthGuard::Platform, $user->email, Identities::PASSWORD)))->toContain('wait')
        ->and(collect($this->alerts->raised)->where('0', 'login_lockout')->where('1.scope', 'ip'))->toHaveCount(1);
});

test('AC3: unknown account, unknown school and wrong password give the same message; unknown accounts lock too', function () {
    $school = Identities::school('ac3');
    $user = Identities::schoolUser($school, ['username' => 'mkollie'], ['teacher' => null]);

    $messages = [
        errorOf(Identities::attempt(AuthGuard::School, 'mkollie', 'wrong-password-1', $school->school_code)),
        errorOf(Identities::attempt(AuthGuard::School, 'nosuchuser', 'wrong-password-1', $school->school_code)),
        errorOf(Identities::attempt(AuthGuard::School, 'mkollie', Identities::PASSWORD, 'ZZ999999')),
        errorOf(Identities::attempt(AuthGuard::Platform, 'nobody@example.test', 'wrong-password-1')),
    ];

    expect(array_unique($messages))->toBe([Authenticator::GENERIC_FAILURE]);

    foreach (range(1, 6) as $_) {
        Identities::attempt(AuthGuard::Platform, 'ghost@example.test', 'wrong-password-1');
        $this->travel(61)->seconds();
    }
    expect(errorOf(Identities::attempt(AuthGuard::Platform, 'ghost@example.test', 'wrong-password-1')))->toContain('wait');
});

test('AC3: every sign-in outcome is in the login history with a hashed IP and no raw user agent', function () {
    $school = Identities::school('ac3h');
    $user = Identities::schoolUser($school, ['username' => 'jdoe'], ['teacher' => null]);
    Identities::attempt(AuthGuard::School, 'jdoe', 'wrong-password-1', $school->school_code);
    Identities::login($user, $school);

    Identities::in($school, function () use ($user) {
        $events = LoginEvent::query()->where('user_id', $user->id)->orderBy('occurred_at')->get();
        expect($events->pluck('outcome')->all())->toBe([LoginEvents::FAILED, LoginEvents::SUCCEEDED])
            ->and($events->first()->ip_hash)->toMatch('/^[0-9a-f]{64}$/')
            ->and($events->first()->user_agent_summary)->toMatch('/ on .+ \((phone|tablet|desktop|unknown)\)$/')
            ->and($events->first()->user_agent_summary)->not->toContain('Mozilla')
            ->and($events->first()->installation_id)->toMatch('/^[0-9a-f-]{36}$/');
    });
});

// --- Password reset ----------------------------------------------------------------------------------------------

function requestReset(AuthGuard $side, string $identifier, ?string $code = null)
{
    return Livewire::test(ForgotPassword::class, ['side' => $side->value])
        ->set('schoolCode', (string) $code)->set('identifier', $identifier)->call('submit');
}

function tokenFrom(RecordingMessenger $messages): string
{
    preg_match('/reset-password\/(?:[A-Z0-9-]+\/)?([A-Za-z0-9]{48})/', $messages->for('password_reset')[0]->text, $m);

    return $m[1];
}

test('AC3: the reset request answers the same whether or not the account exists, and sends only for a real one', function () {
    $user = Identities::central('platform');

    requestReset(AuthGuard::Platform, 'nobody@example.test')->assertSet('sent', true)->assertSee(ForgotPassword::SENT);
    expect($this->messages->for('password_reset'))->toBeEmpty();

    requestReset(AuthGuard::Platform, $user->email)->assertSet('sent', true)->assertSee(ForgotPassword::SENT);
    expect($this->messages->for('password_reset'))->toHaveCount(1)
        ->and($this->messages->for('password_reset')[0]->to)->toBe($user->email);
});

test('AC3: a reset token works once', function () {
    $user = Identities::central('platform');
    requestReset(AuthGuard::Platform, $user->email);
    $token = tokenFrom($this->messages);

    Livewire::test(ResetPassword::class, ['side' => 'platform', 'token' => $token])
        ->set('password', 'a brand new long passphrase')->set('password_confirmation', 'a brand new long passphrase')
        ->call('submit')->assertHasNoErrors()->assertRedirect(route('platform.login'));

    expect(Hash::check('a brand new long passphrase', $user->refresh()->password))->toBeTrue();

    Livewire::test(ResetPassword::class, ['side' => 'platform', 'token' => $token])
        ->set('password', 'another long passphrase')->set('password_confirmation', 'another long passphrase')
        ->call('submit')->assertHasErrors('form');
});

test('AC3: a reset token expires after 30 minutes', function () {
    $user = Identities::central('platform');
    requestReset(AuthGuard::Platform, $user->email);
    $token = tokenFrom($this->messages);
    $this->travel(31)->minutes();

    Livewire::test(ResetPassword::class, ['side' => 'platform', 'token' => $token])
        ->set('password', 'a brand new long passphrase')->set('password_confirmation', 'a brand new long passphrase')
        ->call('submit')->assertHasErrors('form');
    expect(Hash::check(Identities::PASSWORD, $user->refresh()->password))->toBeTrue();
});

test('AC3: a school user without email resets by SMS; the reset ends every session', function () {
    $school = Identities::school('ac3r');
    $parent = Identities::schoolUser($school, ['username' => 'parent1', 'email' => null, 'phone' => '+231770000001', 'user_type' => 'parent']);
    Identities::login($parent, $school)->assertRedirect(route('parent.home'));

    requestReset(AuthGuard::School, 'parent1', $school->school_code);
    $sms = $this->messages->for('password_reset')[0];
    expect($sms->channel)->toBe('sms')->and($sms->to)->toBe('+231770000001')->and($sms->text)->toContain('/school/reset-password/'.$school->school_code.'/');

    Livewire::test(ResetPassword::class, ['side' => 'school', 'token' => tokenFrom($this->messages), 'school' => $school->school_code])
        ->set('password', 'a brand new long passphrase')->set('password_confirmation', 'a brand new long passphrase')
        ->call('submit')->assertHasNoErrors();

    Identities::fresh();
    $this->get(route('parent.home'))->assertRedirect(route('school.login'));
});

test('AC3: the password policy needs 10 characters and refuses common passwords', function () {
    $check = fn (string $p) => validator(['password' => $p, 'password_confirmation' => $p], ['password' => PasswordPolicy::rules()])->passes();

    expect($check('short1234'))->toBeFalse()
        ->and($check('password123'))->toBeFalse()
        ->and($check('Liberia2025'))->toBeFalse()
        ->and($check('river mangrove sunrise'))->toBeTrue()
        ->and(config('alt.auth.password.min_length'))->toBe(10);
});

// --- Sessions ----------------------------------------------------------------------------------------------------

test('AC3: idle timeout is 30 minutes for a teacher and 15 for a privileged user', function () {
    $school = Identities::school('ac3s');
    $teacher = Identities::schoolUser($school, [], ['teacher' => null]);
    Identities::login($teacher, $school);
    $this->travel(29)->minutes();
    Identities::fresh();
    $this->get(route('school.home'))->assertOk();
    $this->travel(31)->minutes();
    Identities::fresh();
    $this->get(route('school.home'))->assertRedirect(route('school.login'));

    $admin = Identities::central('platform');
    Identities::signedIn($admin);
    $this->travel(14)->minutes();
    Identities::fresh();
    $this->get(route('platform.home'))->assertOk();
    $this->travel(16)->minutes();
    Identities::fresh();
    $this->get(route('platform.home'))->assertRedirect(route('platform.login'));
});

test('AC3: absolute timeout is 12 hours, or 8 for a privileged user, even with activity', function () {
    $school = Identities::school('ac3a');
    $teacher = Identities::schoolUser($school, [], ['teacher' => null]);
    Identities::login($teacher, $school);

    foreach (range(1, 24) as $_) {
        $this->travel(29)->minutes();
        Identities::fresh();
        $this->get(route('school.home'))->assertOk();
    }
    $this->travel(29)->minutes(); // 12 h 25 min after sign-in
    Identities::fresh();
    $this->get(route('school.home'))->assertRedirect(route('school.login'));

    $admin = Identities::central('platform');
    Identities::signedIn($admin);
    foreach (range(1, 34) as $_) {
        $this->travel(14)->minutes();
        Identities::fresh();
        $this->get(route('platform.home'))->assertOk();
    }
    $this->travel(14)->minutes(); // 7 h 56 min after sign-in + 14 min = past 8 h
    Identities::fresh();
    $this->get(route('platform.home'))->assertRedirect(route('platform.login'));
});

test('AC3: the session list shows the user\'s sessions and "sign out others" ends them', function () {
    $user = Identities::central('platform');
    Identities::signedIn($user);
    $first = $this->app['session']->driver()->all();
    $this->app['session']->driver()->flush();
    Identities::signedIn($user);

    Identities::fresh();
    $this->get(route('platform.sessions'))->assertOk()->assertSee('This session')->assertSee('Signed in');
    expect($user->userSessions()->whereNull('ended_at')->count())->toBe(2);

    Identities::fresh();
    $this->post(route('platform.sessions.others'))->assertRedirect(route('platform.sessions'));
    expect($user->userSessions()->whereNull('ended_at')->count())->toBe(1);

    // The other browser is signed out at its next request.
    $this->app['session']->driver()->flush();
    $this->app['session']->driver()->put($first);
    Identities::fresh();
    $this->get(route('platform.home'))->assertRedirect(route('platform.login'));
});

test('AC3: sensitive actions need re-authentication within 10 minutes', function () {
    $user = Identities::central('platform');
    Identities::signedIn($user);

    Identities::fresh();
    $this->post(route('platform.sessions.others'))->assertRedirect(route('platform.sessions'));
    $this->travel(11)->minutes();
    Identities::fresh();
    $this->post(route('platform.sessions.others'))->assertRedirect(route('platform.confirm'));

    Livewire::test(ConfirmIdentity::class, ['guard' => 'platform'])
        ->set('password', Identities::PASSWORD)->set('code', Identities::codeFor($user))->call('confirm')->assertHasNoErrors();
    Identities::fresh();
    $this->post(route('platform.sessions.others'))->assertRedirect(route('platform.sessions'));

    Livewire::test(ConfirmIdentity::class, ['guard' => 'platform'])
        ->set('password', 'wrong-password-1')->set('code', '000000')->call('confirm')->assertHasErrors('form');
});

test('AC3: session cookies are HTTP-only and SameSite=Lax always, and Secure outside local and testing', function () {
    expect(config('session.http_only'))->toBeTrue()->and(config('session.same_site'))->toBe('lax');

    $original = $_SERVER['APP_ENV'] ?? null;
    $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'production';
    putenv('APP_ENV=production');
    $production = require config_path('session.php');
    $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = $original ?? 'testing';
    putenv('APP_ENV='.($original ?? 'testing'));

    expect($production['secure'])->toBeTrue()->and($production['http_only'])->toBeTrue()->and($production['same_site'])->toBe('lax');
});
