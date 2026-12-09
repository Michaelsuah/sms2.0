<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Matching;

/**
 * What a school sees of a possible match in the network: masked, minimal details only (§10.2.2 C) — initials, birth
 * year and the name of the most recent school — with an opaque one-time reference. Never a Learner ID the registrar did
 * not type, a full name, a date of birth, a Student ID or any record of another school.
 */
final readonly class MaskedCandidate
{
    /** @param list<MatchReason> $reasons */
    public function __construct(
        public string $reference,
        public string $initials,
        public int $birthYear,
        public ?string $recentSchool,
        public MatchStrength $strength,
        public array $reasons,
        public bool $registeredHere,
    ) {}

    /** @return list<string> */
    public function reasonLabels(): array
    {
        return array_map(fn (MatchReason $r) => $r->label(), $this->reasons);
    }
}
