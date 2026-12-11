<?php

declare(strict_types=1);

namespace App\Integrations\Sms;

use RuntimeException;

/** A retryable provider failure (timeout, outage). The queue retries with backoff; after the last try it is a pre-acceptance failure. */
final class TransientSmsFailure extends RuntimeException {}
