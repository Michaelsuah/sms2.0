<?php

declare(strict_types=1);

namespace Tests\Fixtures\FeatureManagement;

use App\Modules\FeatureManagement\Jobs\FeatureAware;
use App\Modules\FeatureManagement\Jobs\FeatureAwareJob;
use App\Modules\FeatureManagement\Jobs\FeatureJobKind;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** A background job of the sample module (overdue reminders, or a retention/export job). Records each run. */
final class SampleLoanJob implements FeatureAwareJob, ShouldQueue
{
    use Dispatchable;
    use FeatureAware;
    use InteractsWithQueue;
    use Queueable;

    /** @var list<string> */
    public static array $ran = [];

    public function __construct(public readonly string $kind = 'regular') {}

    public function featureKey(): string
    {
        return SampleModule::FEATURE;
    }

    public function featureJobKind(): FeatureJobKind
    {
        return FeatureJobKind::from($this->kind);
    }

    public function handle(): void
    {
        self::$ran[] = $this->kind.':'.$this->tenantId;
    }
}
