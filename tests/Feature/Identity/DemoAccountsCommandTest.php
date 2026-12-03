<?php

declare(strict_types=1);

use App\Modules\Authorization\Geo\GeoScope;
use App\Modules\FeatureManagement\Catalog\FeatureCatalogSync;
use App\Modules\Identity\Console\DemoAccountsCommand;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Registry\Models\County;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Fixtures\Identity\Identities;

uses(RefreshDatabase::class);

// The school accounts use the fixed demo1/demo2 tenants and are checked against the local stack (run-demo skill);
// these tests cover the guard and the central accounts, without creating fixed-name school databases in parallel runs.

beforeEach(function () {
    Identities::centralCatalog();
    app(FeatureCatalogSync::class)->sync();
});

test('demo:accounts refuses to run outside local development and the test suite', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('demo:accounts')->assertFailed();

    expect(CentralUser::query()->count())->toBe(0);
});

test('demo:accounts creates platform and governance accounts with the demo password, MFA and geographic scope', function () {
    $this->artisan('demo:accounts')->assertSuccessful();

    $admin = CentralUser::query()->where('email', 'superadmin@'.DemoAccountsCommand::DOMAIN)->sole();
    expect(Hash::check(DemoAccountsCommand::PASSWORD, $admin->password))->toBeTrue()
        ->and($admin->roles()->pluck('key')->all())->toContain('platform_super_administrator', 'demo_all_platform_permissions')
        // D-61: every central identity must use two-step login, so a confirmed authenticator is set up.
        ->and($admin->mfaFactors()->whereNotNull('confirmed_at')->count())->toBe(1);

    $county = CentralUser::query()->where('email', 'county.officer@'.DemoAccountsCommand::DOMAIN)->sole();
    $deo = CentralUser::query()->where('email', 'deo@'.DemoAccountsCommand::DOMAIN)->sole();
    expect($county->domain)->toBe('governance')
        ->and(GeoScope::for($county)->isEmpty())->toBeFalse()
        ->and(GeoScope::for($deo)->isEmpty())->toBeFalse()
        ->and(County::query()->where('name', 'Demo County')->exists())->toBeTrue();
});

test('demo:accounts is safe to run again and keeps the authenticator', function () {
    $this->artisan('demo:accounts')->assertSuccessful();
    $admin = CentralUser::query()->where('email', 'superadmin@'.DemoAccountsCommand::DOMAIN)->sole();
    $factor = $admin->mfaFactors()->sole()->id;
    $admin->forceFill(['password' => 'a changed passphrase'])->save();

    $this->artisan('demo:accounts')->assertSuccessful();
    $this->artisan('demo:accounts', ['--codes' => true])->assertSuccessful();

    $admin->refresh();
    expect(CentralUser::query()->where('email', 'like', '%@'.DemoAccountsCommand::DOMAIN)->count())->toBe(5)
        ->and($admin->mfaFactors()->sole()->id)->toBe($factor)
        ->and(Hash::check(DemoAccountsCommand::PASSWORD, $admin->password))->toBeTrue();
});
