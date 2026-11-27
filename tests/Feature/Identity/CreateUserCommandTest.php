<?php

declare(strict_types=1);

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Identity\Identities;

uses(RefreshDatabase::class);

test('identity:create-user creates a platform account with a policy-checked password typed in secret', function () {
    $this->artisan('identity:create-user', ['domain' => 'platform', '--email' => 'Admin@Example.test', '--name' => 'First Admin'])
        ->expectsQuestion('Password', 'a long first passphrase')
        ->assertSuccessful();

    expect(CentralUser::query()->where('email', 'admin@example.test')->sole()->domain)->toBe('platform');
});

test('identity:create-user refuses a weak password and an unknown school', function () {
    $this->artisan('identity:create-user', ['domain' => 'governance', '--email' => 'a@example.test', '--name' => 'A'])
        ->expectsQuestion('Password', 'password123')->assertFailed();
    $this->artisan('identity:create-user', ['domain' => 'school', '--school' => 'NOPE', '--name' => 'A', '--username' => 'a'])
        ->expectsQuestion('Password', 'a long first passphrase')->assertFailed();

    expect(CentralUser::query()->count())->toBe(0);
});

test('identity:create-user creates a school account in that school only', function () {
    $school = Identities::school('cu');
    $this->artisan('identity:create-user', ['domain' => 'school', '--school' => $school->school_code, '--name' => 'Musu Doe', '--username' => 'mdoe'])
        ->expectsQuestion('Password', 'a long first passphrase')->assertSuccessful();

    expect(Identities::in($school, fn () => SchoolUser::query()->where('username', 'mdoe')->count()))->toBe(1);
});
