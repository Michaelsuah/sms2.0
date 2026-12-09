<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Service;

/** The Learner ID given to a registration (new or reused) and its pending central registration row. */
final readonly class Reservation
{
    public function __construct(
        public string $registrationId,
        public string $learnerId,
        public bool $reused,
        public bool $retried,
        public int $flaggedForReview,
    ) {}
}
