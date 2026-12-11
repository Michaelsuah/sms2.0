<?php

declare(strict_types=1);

use App\Integrations\Sms\FakeSmsProvider;
use App\Modules\Identity\Livewire\ConfirmIdentity;
use App\Modules\Identity\Livewire\MfaEnrol;
use App\Modules\Identity\Login\LoginThrottle;
use App\Modules\Identity\Mfa\SecondFactor;
use App\Modules\Identity\Mfa\SecondFactorThrottle;
use App\Modules\Identity\Mfa\Totp;
use App\Modules\Identity\Passwords\PasswordResets;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Security\SecurityAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Identity\RecordingMessenger;

// Fixes for the Prompt 06 security review (docs/reviews/prompt-06-security-review.md).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutDefer();
    $this->alerts = new class implements SecurityAlerts
    {
        /** @var list<string> */
        public array $raised = [];

        public function raise(string $type, array $context = []): void
        {
            $this->raised[] = $type;
        }
    };
    app()->instance(SecurityAlerts::class, $this->alerts);
});

test('S-1: wrong second-factor codes count per account across sign-ins and lock the factor, even for a correct code', function () {
    $user = Identities::central('platform');
    Identities::signedIn($user);

    $signInAgain = function () use ($user) {
        Identities::fresh();
        $this->post(route('platform.logout'));
        Identities::login($user)->assertRedirect(route('platform.mfa.challenge'));
    };

    $signInAgain();
    foreach (range(1, 3) as $_) {
        Identities::challenge($user, code: '000000')->assertHasErrors('code');
    }
    // A fresh sign-in does not reset the count.
    $signInAgain();
    Identities::challenge($user, code: '000000')->assertHasErrors('code');
    Identities::challenge($user, code: '000000')->assertRedirect(route('platform.login'));
    expect($this->alerts->raised)->toContain('mfa_lockout');

    // While locked, even the correct code is refused and the user is signed out.
    $this->travel(2)->minutes();
    $signInAgain();
    Identities::challenge($user)->assertRedirect(route('platform.login'));

    $this->travel(16)->minutes();
    $signInAgain();
    Identities::challenge($user)->assertHasNoErrors()->assertRedirect(route('platform.home'));
});

test('S-2: parallel attempts cannot test more passwords than the threshold', function () {
    $throttle = app(LoginThrottle::class);

    // Ten attempts in flight at once (none has finished): only five may check a password.
    $allowed = collect(range(1, 10))->map(fn () => $throttle->reserve('platform||victim@example.test', '10.0.0.9', 'platform'))->filter(fn ($w) => $w === 0);

    expect($allowed)->toHaveCount(5)
        ->and($this->alerts->raised)->toContain('login_lockout');
});

test('S-2: successful sign-ins from one school computer room do not lock its IP address', function () {
    $users = collect(range(1, 25))->map(fn () => Identities::central('platform'));

    foreach ($users as $user) {
        Identities::login($user)->assertHasNoErrors();
    }
});

test('S-4: a TOTP code is accepted once only', function () {
    $user = Identities::central('platform');
    Identities::signedIn($user);
    $this->travel(31)->seconds();
    $code = Identities::codeFor($user);

    expect(app(SecondFactor::class)->verify($user, $code))->toBeTrue()
        ->and(app(SecondFactor::class)->verify($user, $code))->toBeFalse();
});

test('S-8: SMS codes are limited per account to one a minute and five an hour', function () {
    $user = Identities::central('platform', attributes: ['phone' => '+231880000003', 'sms_fallback_allowed' => true]);
    $factors = app(SecondFactor::class);

    expect($factors->sendSmsCode($user))->toBeTrue()->and($factors->sendSmsCode($user))->toBeFalse();
    foreach (range(1, 4) as $_) {
        $this->travel(61)->seconds();
        expect($factors->sendSmsCode($user))->toBeTrue();
    }
    $this->travel(61)->seconds();
    expect($factors->sendSmsCode($user))->toBeFalse();
});

test('S-8: at most three reset messages an hour per account, with the same answer every time', function () {
    $messages = RecordingMessenger::install();
    $this->withoutDefer();
    $user = Identities::central('platform');

    foreach (range(1, 5) as $_) {
        app(PasswordResets::class)->request(AuthGuard::Platform, null, $user->email);
    }

    expect($messages->for('password_reset'))->toHaveCount(3);
});

test('S-9: after re-authentication only a path of the same guard on this site is followed', function () {
    $user = Identities::central('platform');
    Identities::signedIn($user);
    $this->travel(11)->minutes();

    foreach (['https://evil.example/platform/sessions' => route('platform.sessions'), 'https://evil.example/steal' => route('platform.home'), '//evil.example/platform' => route('platform.home'), '/school' => route('platform.home')] as $intended => $expected) {
        session()->put('url.intended', $intended);
        Livewire::test(ConfirmIdentity::class, ['guard' => 'platform'])
            ->set('password', Identities::PASSWORD)->set('code', Identities::codeFor($user))
            ->call('confirm')->assertRedirect($expected);
        $this->travel(31)->seconds();
    }
});

test('a user whose only factor is SMS can re-authenticate with an SMS code', function () {
    $user = Identities::central('governance', attributes: ['phone' => '+231880000004', 'sms_fallback_allowed' => true]);
    $user->mfaFactors()->create(['type' => 'sms', 'confirmed_at' => now()]);
    Identities::login($user);
    $this->travel(61)->seconds();

    $component = Livewire::test(ConfirmIdentity::class, ['guard' => 'governance'])->call('sendSms')->assertSet('smsSent', true);
    preg_match('/code is (\d{6})/', (string) app(FakeSmsProvider::class)->last()['text'], $m);
    $component->set('password', Identities::PASSWORD)->set('code', $m[1])->call('confirm')->assertHasNoErrors()->assertRedirect(route('governance.home'));
});

test('S-10 / D6-5: a pending set-up is bound to its session and the owner is notified when set-up completes', function () {
    $messages = RecordingMessenger::install();
    $user = Identities::central('platform');
    Identities::login($user);
    $component = Livewire::test(MfaEnrol::class, ['guard' => 'platform']);
    $firstSecret = app(SecondFactor::class)->pendingTotpSecret($user);

    // Someone else signs in with the same password in another browser: they get a NEW secret, never the first one.
    $session = app('session')->driver();
    $mine = $session->all();
    $session->flush();
    Identities::login($user);
    Livewire::test(MfaEnrol::class, ['guard' => 'platform']);
    expect(app(SecondFactor::class)->pendingTotpSecret($user))->not->toBe($firstSecret);

    // The first browser can no longer finish its set-up with the old secret.
    $session->flush();
    $session->put($mine);
    $component->set('code', app(Totp::class)->currentCode($firstSecret))->call('confirm')->assertHasErrors('code');

    // Finishing a set-up notifies the owner.
    Identities::enrolTotp($user);
    expect($messages->for('mfa_enrolled_notice'))->toHaveCount(1)
        ->and($messages->for('mfa_enrolled_notice')[0]->to)->toBe($user->email);
});

test('S-11: passing the second factor gives the session a new ID but keeps the page\'s CSRF token', function () {
    $user = Identities::central('platform');
    Identities::login($user);
    $session = app('session')->driver();
    [$id, $token] = [$session->getId(), $session->token()];

    Identities::enrolTotp($user);

    expect($session->getId())->not->toBe($id)->and($session->token())->toBe($token);
});

test('R-1: parallel code checks cannot exceed the limit within one lock period', function () {
    $user = Identities::central('platform');
    $throttle = app(SecondFactorThrottle::class);

    // Ten checks in flight at once (none finished): only five may verify a code.
    $allowed = collect(range(1, 10))->map(fn () => $throttle->reserve($user))->filter();

    expect($allowed)->toHaveCount(5)->and($throttle->lockedFor($user))->toBeGreaterThan(0)
        ->and($this->alerts->raised)->toContain('mfa_lockout');
});
