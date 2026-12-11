<?php

declare(strict_types=1);

use App\Integrations\Sms\FakeSmsProvider;
use App\Modules\Identity\Livewire\MfaChallenge;
use App\Modules\Identity\Livewire\MfaEnrol;
use App\Modules\Identity\Mfa\SecondFactor;
use App\Modules\Notifications\Security\EngineSmsGateway;
use App\Modules\SmsCredits\Models\LedgerEntry;
use App\Support\Notifications\SecurityMessage;
use App\Support\Notifications\SmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;

// §18.5 D-61: SMS one-time codes are a fallback where a smartphone is not available, only for users an
// administrator allowed, through the Notification Engine (Prompt 18; the Fake SMS provider in tests), charged to the
// platform security allocation (Q-057).

uses(RefreshDatabase::class);

function smsCode(): string
{
    preg_match('/code is (\d{6})/', (string) app(FakeSmsProvider::class)->last()['text'], $m);

    return $m[1];
}

test('the SMS fallback is offered only when an administrator allowed it and a phone number is on record', function () {
    $factors = app(SecondFactor::class);

    expect($factors->smsAvailable(Identities::central('platform', attributes: ['phone' => '+231880000001'])))->toBeFalse()
        ->and($factors->smsAvailable(Identities::central('platform', attributes: ['sms_fallback_allowed' => true])))->toBeFalse()
        ->and($factors->sendSmsCode(Identities::central('platform')))->toBeFalse()
        ->and(app(SmsGateway::class))->toBeInstanceOf(EngineSmsGateway::class)
        ->and(app(FakeSmsProvider::class)->sent())->toBe([]);
});

test('a user without a smartphone enrols and signs in with SMS codes charged to the platform', function () {
    $user = Identities::central('governance', attributes: ['phone' => '+231880000002', 'sms_fallback_allowed' => true]);
    Identities::login($user)->assertRedirect(route('governance.mfa.enrol'));

    $enrol = Livewire::test(MfaEnrol::class, ['guard' => 'governance'])->call('sendSms')->assertSet('smsSent', true);
    $sent = app(FakeSmsProvider::class)->last();
    // Through the Notification Engine (Prompt 18): charged to the platform security allocation, never a school (Q-057).
    expect($sent['to'])->toBe('+231880000002')->and($sent['reference'])->toStartWith('security:mfa_sms_code:')
        ->and(LedgerEntry::query()->where('billing', SecurityMessage::BILLING)->where('source_module', 'security')->where('entry_type', 'consumption')->exists())->toBeTrue();
    $enrol->set('code', '000000')->call('confirmSms')->assertHasErrors('code');
    $enrol->set('code', smsCode())->call('confirmSms')->assertHasNoErrors();
    expect($enrol->get('recoveryCodes'))->toHaveCount(10);

    Identities::fresh();
    $this->post(route('governance.logout'));
    Identities::login($user)->assertRedirect(route('governance.mfa.challenge'));
    $this->travel(61)->seconds();
    $challenge = Livewire::test(MfaChallenge::class, ['guard' => 'governance'])->call('sendSms');
    $code = smsCode();
    $this->travel(11)->minutes();
    $challenge->set('code', $code)->call('verify')->assertHasErrors('code');
    $this->travel(61)->seconds();
    Livewire::test(MfaChallenge::class, ['guard' => 'governance'])->call('sendSms')->set('code', smsCode())->call('verify')
        ->assertHasNoErrors()->assertRedirect(route('governance.home'));
});

test('five wrong second-factor codes end the sign-in', function () {
    $user = Identities::central('platform');
    Identities::signedIn($user);
    Identities::fresh();
    $this->post(route('platform.logout'));
    Identities::login($user);

    foreach (range(1, 4) as $_) {
        Identities::challenge($user, code: '000000')->assertHasErrors('code');
    }
    Identities::challenge($user, code: '000000')->assertRedirect(route('platform.login'));

    Identities::fresh();
    $this->get(route('platform.home'))->assertRedirect(route('platform.login'));
});
