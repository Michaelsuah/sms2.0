<?php

declare(strict_types=1);

namespace App\Integrations\Sms;

use LogicException;

/** The configured provider cannot be used (EV-10 not met, or an unknown key). Nothing is sent and nothing is charged. */
final class SmsProviderUnavailable extends LogicException {}
