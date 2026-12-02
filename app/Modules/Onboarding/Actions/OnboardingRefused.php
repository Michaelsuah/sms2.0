<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use RuntimeException;

/** A plain-language refusal of an onboarding, provisioning, change-request or support action (shown to the user). */
final class OnboardingRefused extends RuntimeException {}
