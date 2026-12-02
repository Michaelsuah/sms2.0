<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Provisioning;

use RuntimeException;

/** A provisioning step that cannot continue for a reason an administrator can fix; the message is shown as is. */
final class ProvisioningRefused extends RuntimeException {}
