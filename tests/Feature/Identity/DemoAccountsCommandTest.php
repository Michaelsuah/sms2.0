<?php

declare(strict_types=1);

use App\Modules\Authorization\Geo\GeoScope;
use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\FeatureManagement\Catalog\FeatureCatalog;
use App\Modules\FeatureManagement\Catalog\FeatureCatalogSync;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\FeatureManagement\Models\Feature;
use App\Modules\Identity\Console\DemoAccountsCommand;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Registry\Models\County;
use App\Support\Audit\AuditEvent;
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

test('demo:accounts releases entries a local database still holds as In development, as the code catalog does, and nothing else', function () {
    // A database created before a prompt released these modules: the sync never changes an existing release status.
    Feature::query()->whereIn('key', ['students', 'platform.learner_identity'])->update(['release_status' => ReleaseStatus::InDevelopment->value]);
    Feature::query()->where('key', 'platform.mapping')->update(['release_status' => ReleaseStatus::Retired->value]);
    // A fixed entry's release status cannot be changed at all: it is skipped, never a refusal that stops the command.
    Feature::query()->where('key', 'platform.features')->update(['release_status' => ReleaseStatus::InDevelopment->value]);
    $unreleased = Feature::query()->where('key', 'library')->value('release_status');

    $this->artisan('demo:accounts')->assertSuccessful();

    $status = fn (string $key) => Feature::query()->where('key', $key)->value('release_status');
    $admin = CentralUser::query()->where('email', 'superadmin@'.DemoAccountsCommand::DOMAIN)->sole();
    $event = AuditEvent::query()->where('action', 'features.release_status_changed')->get();
    expect($status('students'))->toBe(FeatureCatalog::get('students')->initialRelease)
        ->and($status('platform.learner_identity'))->toBe(FeatureCatalog::get('platform.learner_identity')->initialRelease)
        ->and($status('platform.features'))->toBe(ReleaseStatus::InDevelopment)
        // Never taken back or out of retirement, and never ahead of the code catalog.
        ->and($status('platform.mapping'))->toBe(ReleaseStatus::Retired)
        ->and($status('library'))->toBe($unreleased)
        // Through the normal audited path, by the demo super administrator.
        ->and($event)->toHaveCount(2)
        ->and($event->pluck('actor_id')->unique()->all())->toBe([$admin->id]);

    // Running again changes nothing.
    $this->artisan('demo:accounts')->assertSuccessful();
    expect(AuditEvent::query()->where('action', 'features.release_status_changed')->count())->toBe(2);
});

test('demo:accounts still creates every account when the super administrator cannot change release status', function () {
    Feature::query()->where('key', 'students')->update(['release_status' => ReleaseStatus::InDevelopment->value]);
    // A database whose central permissions were never seeded: the demo role carries no platform permission.
    CentralPermission::query()->where('key', 'features.activate')->delete();

    $this->artisan('demo:accounts')->expectsOutputToContain('cannot change release status')->assertSuccessful();

    expect(Feature::query()->where('key', 'students')->value('release_status'))->toBe(ReleaseStatus::InDevelopment)
        ->and(CentralUser::query()->where('email', 'like', '%@'.DemoAccountsCommand::DOMAIN)->count())->toBe(5);
});
