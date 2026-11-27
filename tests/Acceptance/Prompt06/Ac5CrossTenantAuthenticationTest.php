<?php

declare(strict_types=1);

use App\Modules\Identity\Login\Authenticator;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Identity\Identities;

// AC5 (Prompt 06 §11, TEN-03): the two isolation tests the prompt names. The full cross-tenant authentication set
// is tests/Isolation/AuthenticationIsolationTest.php (isolation group).

uses(RefreshDatabase::class);

test('AC5: a user of A cannot authenticate with A\'s credentials against school code B', function () {
    $a = Identities::school('ac5a');
    $b = Identities::school('ac5b');
    $user = Identities::schoolUser($a, ['username' => 'ftoe'], ['school_administrator' => null]);

    expect(Identities::attempt(AuthGuard::School, 'ftoe', Identities::PASSWORD, $b->school_code)->errors()->first('form'))
        ->toBe(Authenticator::GENERIC_FAILURE);
    Identities::fresh();
    $this->get(route('school.home'))->assertRedirect(route('school.login'));

    Identities::login($user, $a)->assertHasNoErrors();
});

test('AC5: a session cannot be replayed across schools', function () {
    $a = Identities::school('ac5c');
    $b = Identities::school('ac5d');
    $user = Identities::schoolUser($a, [], ['teacher' => null]);
    Identities::login($user, $a);
    Identities::fresh();
    $this->get(route('school.home'))->assertOk();

    session()->put(ResolveTenant::SESSION_KEY, $b->id);
    Identities::fresh();
    $this->get(route('school.home'))->assertRedirect(route('school.login'));
});
