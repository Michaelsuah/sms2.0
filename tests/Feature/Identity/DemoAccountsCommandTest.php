<?php

declare(strict_types=1);

use App\Modules\Identity\Console\DemoAccountsCommand;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Fixtures\Identity\Identities;

// make demo-accounts (local development only): one sign-in per main role, a password typed by the developer.

uses(RefreshDatabase::class);

beforeEach(function () {
    Identities::centralCatalog();
    $this->school = Identities::school('dm');
    $this->school->forceFill(['school_code' => null])->save();
});

function runDemo($test, array $options = [], string $password = 'a long demo passphrase'): mixed
{
    return $test->artisan('demo:accounts', ['--no-setup' => true, '--school' => [$test->school->key], ...$options])
        ->expectsQuestion('Password for every demo account (at least 10 characters)', $password)
        ->expectsQuestion('Type it again', $password);
}

test('it creates platform, governance and school sign-ins with the typed password, and gives the school a code', function () {
    runDemo($this)->assertSuccessful();

    $admin = CentralUser::query()->where('email', 'admin@demo.local')->sole();
    expect($admin->domain)->toBe('platform')
        ->and(Hash::check('a long demo passphrase', $admin->password))->toBeTrue()
        ->and($admin->roles()->pluck('key')->all())->toContain('platform_super_administrator', DemoAccountsCommand::FEATURE_ROLE)
        ->and(CentralRole::query()->where('key', DemoAccountsCommand::FEATURE_ROLE)->sole()->permissions()->pluck('key')->all())
        ->toEqualCanonicalizing(['features.activate', 'plans.manage'])
        ->and(CentralUser::query()->where('email', 'ministry@demo.local')->sole()->domain)->toBe('governance');

    $code = $this->school->refresh()->school_code;
    expect($code)->toMatch('/^[A-Z0-9-]{1,8}$/');

    Identities::in($this->school, function () {
        expect(SchoolUser::query()->pluck('username')->all())->toEqualCanonicalizing(['admin', 'principal', 'teacher', 'bursar', 'registrar', 'librarian', 'student', 'parent'])
            ->and(SchoolUser::query()->where('username', 'student')->sole()->user_type)->toBe('student')
            ->and(SchoolUser::query()->where('username', 'admin')->sole()->roles()->pluck('key')->all())->toBe(['school_administrator']);
    });
});

test('running again keeps existing accounts and their password unless --reset-passwords is given', function () {
    runDemo($this)->assertSuccessful();
    runDemo($this, [], 'another long passphrase')->assertSuccessful();

    expect(CentralUser::query()->where('email', 'admin@demo.local')->count())->toBe(1)
        ->and(Hash::check('a long demo passphrase', CentralUser::query()->where('email', 'admin@demo.local')->sole()->password))->toBeTrue();

    runDemo($this, ['--reset-passwords' => true], 'another long passphrase')->assertSuccessful();
    expect(Hash::check('another long passphrase', CentralUser::query()->where('email', 'admin@demo.local')->sole()->password))->toBeTrue();
});

test('it refuses outside local development, a weak password and two different passwords', function () {
    $this->artisan('demo:accounts', ['--no-setup' => true, '--school' => [$this->school->key]])
        ->expectsQuestion('Password for every demo account (at least 10 characters)', 'short')
        ->expectsQuestion('Type it again', 'short')->assertFailed();
    $this->artisan('demo:accounts', ['--no-setup' => true, '--school' => [$this->school->key]])
        ->expectsQuestion('Password for every demo account (at least 10 characters)', 'a long demo passphrase')
        ->expectsQuestion('Type it again', 'a different passphrase')->assertFailed();

    try {
        app()->detectEnvironment(fn () => 'production');
        $this->artisan('demo:accounts', ['--no-setup' => true])->assertFailed();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    expect(CentralUser::query()->count())->toBe(0);
});

test('school sign-ins are created only in the named school', function () {
    $other = Identities::school('do');
    runDemo($this)->assertSuccessful();

    expect(Identities::in($other, fn () => SchoolUser::query()->count()))->toBe(0)
        ->and(Identities::in($this->school, fn () => SchoolUser::query()->count()))->toBe(8);
})->group('isolation');
