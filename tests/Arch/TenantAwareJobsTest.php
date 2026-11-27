<?php

declare(strict_types=1);

use App\Modules\Tenancy\Jobs\TenantAwareJob;
use App\Modules\Tenancy\Jobs\WithTenantContext;
use Symfony\Component\Finder\Finder;
use Tests\Fixtures\Tenancy\RecordLabelJob;

// TEN-05 (code review C-4): every tenant-aware job runs through WithTenantContext. A job that overrides
// middleware() must keep it, otherwise it would run with no school on a worker, or in the caller's school when
// dispatched synchronously.

/** @return list<class-string<TenantAwareJob>> */
function tenantAwareJobsIn(string $dir, string $namespace): array
{
    $jobs = [];
    foreach (Finder::create()->files()->name('*.php')->in($dir) as $file) {
        $class = $namespace.'\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
        if (class_exists($class) && is_subclass_of($class, TenantAwareJob::class) && ! (new ReflectionClass($class))->isAbstract()) {
            $jobs[] = $class;
        }
    }

    return $jobs;
}

test('every tenant-aware job (app and test fixtures) includes WithTenantContext in its middleware', function () {
    $root = dirname(__DIR__, 2);
    $jobs = [...tenantAwareJobsIn($root.'/app', 'App'), ...tenantAwareJobsIn($root.'/tests/Fixtures', 'Tests\Fixtures')];
    $missing = [];

    foreach ($jobs as $class) {
        $job = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $middleware = method_exists($job, 'middleware') ? (array) $job->middleware() : [];
        if (array_filter($middleware, fn ($m) => $m instanceof WithTenantContext) === []) {
            $missing[] = $class;
        }
    }

    // Positive control: the scan finds the fixture job.
    expect($jobs)->toContain(RecordLabelJob::class)
        ->and($missing)->toBe([]);
});
