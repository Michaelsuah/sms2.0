<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Matching;

/** The answer to a match call: "no likely match", or a short masked list (§10.2.2 C), plus the school's own records. */
final readonly class MatchResult
{
    /**
     * @param  list<MaskedCandidate>  $candidates
     * @param  list<OwnRecord>  $ownRecords
     */
    public function __construct(
        public string $requestId,
        public array $candidates,
        public array $ownRecords,
    ) {}

    public function noLikelyMatch(): bool
    {
        return $this->candidates === [] && $this->ownRecords === [];
    }
}
