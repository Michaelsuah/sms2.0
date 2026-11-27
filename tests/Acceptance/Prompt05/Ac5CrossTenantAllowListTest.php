<?php

declare(strict_types=1);

use App\Modules\Tenancy\CrossTenant\CrossTenantGateway;
use App\Modules\Tenancy\CrossTenant\CrossTenantService;
use App\Modules\Tenancy\Exceptions\CrossTenantAccessDenied;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Finder\Finder;

// AC5 (TEN-11, §9.2.1): only the four allow-listed cross-tenant services can connect across tenants.

uses(RefreshDatabase::class);

test('AC5: the allow-list holds exactly the four services of §9.2.1', function () {
    expect(array_map(fn (CrossTenantService $s) => $s->value, CrossTenantService::cases()))
        ->toBe(['transfer_verification', 'learner_identity', 'reporting_aggregation', 'subscription_sync']);
});

test('AC5: each service declares what it may read, and declares nothing it does not need yet', function () {
    foreach (CrossTenantService::cases() as $service) {
        expect($service->readable())->toBeArray()
            ->and($service->mayRead('audit_events', ['id']))->toBeFalse()
            ->and($service->mayRead('users', ['password']))->toBeFalse();
    }
});

test('AC5: any other service is refused and logged as a security event', function () {
    expect(fn () => app(CrossTenantGateway::class)->service('governance_export'))->toThrow(CrossTenantAccessDenied::class)
        ->and(DB::table('audit_events')->where('action', 'security.cross_tenant_denied')->count())->toBe(1);
});

test('AC5: only CrossTenantGateway may open a school for a cross-tenant service', function () {
    $callers = [];
    foreach (Finder::create()->files()->name('*.php')->in(dirname(__DIR__, 3).'/app') as $file) {
        if (str_contains($file->getContents(), 'runForCrossTenantService(') && ! str_ends_with($file->getRelativePathname(), 'TenantDatabaseResolver.php')) {
            $callers[] = $file->getRelativePathname();
        }
    }

    expect($callers)->toBe(['Modules/Tenancy/CrossTenant/CrossTenantGateway.php']);
});
