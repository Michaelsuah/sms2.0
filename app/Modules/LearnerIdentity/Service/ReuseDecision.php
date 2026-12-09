<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Service;

/** The registrar's confirmation that a candidate IS this learner, with how it was verified (§10.2.2 C). */
final readonly class ReuseDecision
{
    public function __construct(
        public string $reference,
        public VerificationMethod $method,
        public string $note,
        public bool $confirmed,
        public ?string $presentedLearnerId = null,
    ) {}
}
