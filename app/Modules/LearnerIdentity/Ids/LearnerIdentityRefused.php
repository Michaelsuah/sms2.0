<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Ids;

use RuntimeException;

/** A plain-language refusal from the Learner Identity Service, safe to show to the user who asked. */
final class LearnerIdentityRefused extends RuntimeException {}
