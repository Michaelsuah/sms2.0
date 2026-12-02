<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Provisioning;

/** Dispatched before each provisioning step runs (progress hooks and the resume-after-failure tests). */
final readonly class ProvisioningStepStarting
{
    public function __construct(public string $runId, public string $step) {}
}
