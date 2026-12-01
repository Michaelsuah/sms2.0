<?php

declare(strict_types=1);

use App\Modules\Identity\Admin\DomainSwitch;
use App\Modules\Identity\Models\GovernanceIdentityLink;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Identity\Identities;

// §16.3, Q-074: the Principal holds a school and a governance identity, linked by a verified record (requested and
// verified by two different platform administrators). Switching is explicit, audited in both logs, and the
// destination identity must still pass its own second factor.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Identities::school('ds');
    $this->principal = Identities::schoolUser($this->school, [], ['principal' => null]);
    $this->governance = Identities::central('governance');
    $this->maker = Identities::central('platform', adminLevel: 10);
    $this->checker = Identities::central('platform', adminLevel: 10);
    $ref = Identities::in($this->school, fn () => $this->principal->refresh()->opaqueRef());
    $this->link = app(DomainSwitch::class)->requestLink($this->maker, $this->governance, $this->school, $ref);
});

test('a link is verified only by a different platform administrator', function () {
    expect(fn () => app(DomainSwitch::class)->verifyLink($this->maker, $this->link, 'Own request'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DomainSwitch::class)->verifyLink(Identities::central('platform'), $this->link, 'No authority'))->toThrow(AuthorizationException::class);

    app(DomainSwitch::class)->verifyLink($this->checker, $this->link, 'Appointment letter checked');
    expect($this->link->refresh()->status)->toBe(GovernanceIdentityLink::VERIFIED)
        ->and(AuditEvent::query()->whereIn('action', ['identity.governance_link.requested', 'identity.governance_link.verified'])->count())->toBe(2);
});

test('an unverified link does not allow a switch', function () {
    Identities::signedIn($this->principal, $this->school);
    Identities::fresh();

    $this->post(route('school.switch-domain'))->assertForbidden();
});

test('the Principal switches explicitly to governance; it is audited in both logs and needs the governance factor', function () {
    app(DomainSwitch::class)->verifyLink($this->checker, $this->link, 'Appointment letter checked');
    Identities::signedIn($this->principal, $this->school);
    Identities::fresh();
    $this->get(route('school.home'))->assertSee('Switch to school reporting');

    Identities::fresh();
    $this->post(route('school.switch-domain'))->assertRedirect(route('governance.mfa.enrol'));
    Identities::fresh();
    $this->get(route('governance.home'))->assertRedirect(route('governance.mfa.enrol'));

    expect(AuditEvent::query()->where('action', 'identity.domain_switch')->where('domain', 'governance')->count())->toBe(1)
        ->and(Identities::in($this->school, fn () => TenantAuditEvent::query()->where('action', 'identity.domain_switch')->count()))->toBe(1);

    // Only the destination identity is signed in after a switch (architecture review A-5): the school sign-in is gone
    // from the session, and since Prompt 07 the governance session is refused on school routes (403, §16.3; N7-5).
    Identities::fresh();
    expect(session()->has(auth()->guard('school')->getName()))->toBeFalse();
    $this->get(route('school.home'))->assertForbidden();

    Identities::enrolTotp($this->governance);
    Identities::fresh();
    $this->get(route('governance.home'))->assertOk()->assertSee('Switch to my school');
});

test('the switch needs a recent confirmation', function () {
    app(DomainSwitch::class)->verifyLink($this->checker, $this->link, 'Appointment letter checked');
    Identities::signedIn($this->principal, $this->school);
    $this->travel(11)->minutes();
    Identities::fresh();

    $this->post(route('school.switch-domain'))->assertRedirect(route('school.confirm'));
});

test('no other account can be linked: only a governance identity, never platform staff', function () {
    expect(fn () => app(DomainSwitch::class)->requestLink($this->maker, Identities::central('platform'), $this->school, 'x'))
        ->toThrow(InvalidArgumentException::class);
});
