<?php

declare(strict_types=1);

use App\Modules\FeatureManagement\Jobs\FeatureAwareJob;
use App\Modules\FeatureManagement\Jobs\RequireFeatureForJob;
use App\Modules\Tenancy\Jobs\WithTenantContext;
use Symfony\Component\Finder\Finder;

// Prompt 08 task 7 (§8.7.4, FEA-04): every feature job resolves its school first, then checks the feature state, so
// an inactive module's job never runs. A job that overrides middleware() must keep both, in this order.

test('every FeatureAwareJob runs WithTenantContext and then RequireFeatureForJob', function () {
    $root = dirname(__DIR__, 2);
    $jobs = [];
    foreach (['app' => 'App', 'tests/Fixtures' => 'Tests\Fixtures'] as $dir => $namespace) {
        foreach (Finder::create()->files()->name('*.php')->in($root.'/'.$dir) as $file) {
            $class = $namespace.'\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (class_exists($class) && is_subclass_of($class, FeatureAwareJob::class) && ! (new ReflectionClass($class))->isAbstract()) {
                $jobs[] = $class;
            }
        }
    }

    $wrong = [];
    foreach ($jobs as $class) {
        $middleware = array_map(fn ($m) => $m::class, (array) (new ReflectionClass($class))->newInstanceWithoutConstructor()->middleware());
        if (array_values(array_intersect($middleware, [WithTenantContext::class, RequireFeatureForJob::class])) !== [WithTenantContext::class, RequireFeatureForJob::class]) {
            $wrong[] = $class;
        }
    }

    // Positive control: the test-suite sample job is found.
    expect($jobs)->toContain('Tests\Fixtures\FeatureManagement\SampleLoanJob')->and($wrong)->toBe([]);
});
