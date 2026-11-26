<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Illuminate\Log\Logger;
use Monolog\Logger as Monolog;

/** Log channel "tap" that adds the redacting processor (config/logging.php). */
final class RedactPersonalData
{
    public function __construct(private readonly Redactor $redactor) {}

    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof Monolog) {
            $monolog->pushProcessor(new RedactingProcessor($this->redactor));
        }
    }
}
