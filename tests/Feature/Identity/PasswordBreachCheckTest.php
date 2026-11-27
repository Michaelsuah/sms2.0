<?php

declare(strict_types=1);

use App\Modules\Identity\Passwords\PasswordPolicy;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

// AUT-01: the breach-list check (k-anonymity range query) is used when enabled; when the service cannot be reached
// the local list still applies (offline-safe fallback). No test reaches the internet.

function passes(string $p): bool
{
    return validator(['password' => $p, 'password_confirmation' => $p], ['password' => PasswordPolicy::rules()])->passes();
}

test('a password found in the breach list is refused', function () {
    config(['alt.auth.password.breach_check_remote' => true]);
    $suffix = strtoupper(substr(sha1('mango tree in the yard'), 5));
    Http::fake(['api.pwnedpasswords.com/*' => Http::response("{$suffix}:42\r\n", 200)]);

    expect(passes('mango tree in the yard'))->toBeFalse();
});

test('when the breach service is unreachable, the local list still applies', function () {
    config(['alt.auth.password.breach_check_remote' => true]);
    Http::fake(['api.pwnedpasswords.com/*' => fn () => throw new ConnectionException('offline')]);

    expect(passes('mango tree in the yard'))->toBeTrue()
        ->and(passes('password123'))->toBeFalse()
        ->and(passes('qwertyuiop123'))->toBeFalse();
});
