<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Matching;

use App\Modules\LearnerIdentity\Ids\LearnerIdAllocator;
use Carbon\CarbonImmutable;

/**
 * The matching fields a school sends to the Learner Identity Service, and nothing else (§10.2.2 C): names and known
 * variations, date of birth, sex where recorded, previous school code and Student ID, guardian name and phone, a Learner
 * ID the family presented, and external identifiers. Built only from values the registrar entered.
 */
final readonly class MatchFields
{
    /**
     * @param  list<string>  $variations
     * @param  list<array{authority: string, number: string}>  $externalIds
     */
    public function __construct(
        public string $firstName,
        public ?string $middleName,
        public string $lastName,
        public CarbonImmutable $dateOfBirth,
        public ?string $sex = null,
        public array $variations = [],
        public ?string $previousSchoolCode = null,
        public ?string $previousStudentId = null,
        public ?string $guardianName = null,
        public ?string $guardianPhone = null,
        public ?string $presentedLearnerId = null,
        public array $externalIds = [],
    ) {}

    public function nameKey(): string
    {
        return NameKey::of($this->firstName, $this->lastName);
    }

    public function surnameKey(): string
    {
        return NameKey::surname($this->lastName);
    }

    public function presentedLearnerId(): ?string
    {
        return $this->presentedLearnerId === null ? null : LearnerIdAllocator::normalize($this->presentedLearnerId);
    }

    /**
     * Binds a match request to the person it was made for: registering a different person with a candidate reference
     * from this match is refused (ADR 0021 §6).
     */
    public function hash(): string
    {
        $externals = array_map(fn (array $e) => ExternalIdKey::authority($e['authority']).'|'.ExternalIdKey::number($e['number']), $this->externalIds);
        sort($externals);
        $variations = array_map(NameKey::ofFull(...), $this->variations);
        sort($variations);

        // Keyed (review C16-12 / N16-R): the inputs are low-entropy (a name and a birth date), so a plain digest could be
        // reversed by guessing. The key is the application key; the hash lives only as long as the match request.
        return hash_hmac('sha256', (string) json_encode([
            $this->nameKey(), NameKey::tokens((string) $this->middleName), $this->dateOfBirth->toDateString(), $this->sex,
            $variations, $this->previousSchoolCode, $this->previousStudentId === null ? null : strtoupper(trim($this->previousStudentId)),
            $this->guardianName === null ? null : NameKey::tokens($this->guardianName), $this->guardianPhone, $this->presentedLearnerId(), $externals,
        ], JSON_THROW_ON_ERROR), 'learner-match|'.(string) config('app.key'));
    }
}
