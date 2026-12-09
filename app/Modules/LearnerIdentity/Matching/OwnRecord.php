<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Matching;

/** A record of the CALLING school that looks like the same person (§14.4.3 server check). The school's own data. */
final readonly class OwnRecord
{
    public function __construct(
        public string $type,
        public string $id,
        public string $name,
        public ?string $studentId,
        public string $status,
        public string $reason,
    ) {}
}
