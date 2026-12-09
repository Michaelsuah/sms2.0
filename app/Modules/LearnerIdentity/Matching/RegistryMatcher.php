<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Matching;

use App\Modules\LearnerIdentity\Models\Learner;
use App\Modules\LearnerIdentity\Models\LearnerExternalId;
use App\Modules\LearnerIdentity\Models\LearnerNameVariation;
use App\Modules\LearnerIdentity\Models\LearnerRegistration;
use App\Modules\LearnerIdentity\Models\LearnerStatus;

/**
 * Finds candidates in the CENTRAL registry only (§10.2.2 C, ADR 0021 §5). It reads no school database.
 *
 * Reference candidates: the presented Learner ID; the previous Student ID (at the stated previous school when one is
 * given); an external identifier (authority + number). Possible candidates: the same name key or a known variation
 * together with the same date of birth; or the same date of birth with the same phonetic family name and first
 * initial. A merged identity is followed to its survivor; a retired one is never offered. Every query is on an indexed
 * exact value, so the cost does not grow with the network. At most MAX candidates, reference matches first.
 */
final class RegistryMatcher
{
    public const MAX = 5;

    /** Identifier hits dropped by the last find() because no entered detail agreed (review S16-1 / F16-6). */
    public int $uncorroborated = 0;

    /** @return list<array{learner: Learner, reasons: list<MatchReason>}> */
    public function find(MatchFields $fields): array
    {
        /** @var array<string, array{learner: Learner, reasons: list<MatchReason>}> $found */
        $found = [];
        $add = function (?Learner $learner, MatchReason $reason) use (&$found) {
            $learner = $learner === null ? null : $this->current($learner);
            if ($learner === null) {
                return;
            }
            $found[$learner->id] ??= ['learner' => $learner, 'reasons' => []];
            if (! in_array($reason, $found[$learner->id]['reasons'], true)) {
                $found[$learner->id]['reasons'][] = $reason;
            }
        };

        $presented = $fields->presentedLearnerId();
        if ($presented !== null) {
            $add(Learner::query()->where('learner_id', $presented)->first(), MatchReason::LearnerId);
        }

        if ($fields->previousStudentId !== null && trim($fields->previousStudentId) !== '') {
            $query = LearnerRegistration::query()->where('student_id', strtoupper(trim($fields->previousStudentId)))->where('status', '!=', LearnerRegistration::PENDING);
            if ($fields->previousSchoolCode !== null && $fields->previousSchoolCode !== '') {
                $query->where('school_code', $fields->previousSchoolCode);
            }
            foreach ($query->with('learner')->limit(self::MAX)->get() as $registration) {
                $add($registration->learner, MatchReason::PreviousStudentId);
            }
        }

        foreach ($fields->externalIds as $external) {
            $row = LearnerExternalId::query()->where('authority_key', ExternalIdKey::authority($external['authority']))
                ->where('number_key', ExternalIdKey::number($external['number']))->first();
            $add($row === null ? null : Learner::query()->find($row->learner_id), MatchReason::ExternalId);
        }

        $dob = $fields->dateOfBirth->toDateString();
        $keys = array_values(array_unique([$fields->nameKey(), ...array_map(NameKey::ofFull(...), $fields->variations)]));

        foreach (Learner::query()->whereIn('name_key', $keys)->whereDate('date_of_birth', $dob)->limit(self::MAX * 2)->get() as $learner) {
            $add($learner, MatchReason::NameAndBirthDate);
        }

        $variationOwners = LearnerNameVariation::query()->whereIn('name_key', $keys)->limit(self::MAX * 4)->pluck('learner_id')->unique()->all();
        if ($variationOwners !== []) {
            foreach (Learner::query()->whereIn('id', $variationOwners)->whereDate('date_of_birth', $dob)->limit(self::MAX * 2)->get() as $learner) {
                $add($learner, MatchReason::VariationAndBirthDate);
            }
        }

        $initial = NameKey::initial($fields->firstName);
        foreach (Learner::query()->where('surname_key', $fields->surnameKey())->whereDate('date_of_birth', $dob)->limit(self::MAX * 4)->get() as $learner) {
            if ($initial !== '' && NameKey::initial($learner->first_name) === $initial) {
                $add($learner, MatchReason::SoundsAlikeAndBirthDate);
            }
        }

        // An identifier alone does not reveal a learner (reviews S16-1, F16-6; AfroLandTech decision D16-1): a candidate found ONLY by
        // a Learner ID, a previous Student ID or an external identifier is kept only when the entered date of birth or
        // family name agrees with it. Learner IDs and Student IDs are sequential, so without this a registrar could step
        // through them and read every learner's initials, birth year and school.
        $this->uncorroborated = 0;
        foreach ($found as $id => $entry) {
            $byDetails = array_filter($entry['reasons'], fn (MatchReason $r) => $r->strength() !== MatchStrength::Reference);
            if ($byDetails !== []) {
                continue;
            }
            $learner = $entry['learner'];
            if ($learner->date_of_birth->toDateString() !== $dob && $learner->surname_key !== $fields->surnameKey()) {
                unset($found[$id]);
                $this->uncorroborated++;
            }
        }

        $list = array_values($found);
        usort($list, fn (array $a, array $b) => [self::rank($a['reasons']), $a['learner']->sequence] <=> [self::rank($b['reasons']), $b['learner']->sequence]);

        return array_slice($list, 0, self::MAX);
    }

    /** Follows "merged into" to the surviving identity (bounded); a retired identity is never offered. */
    public function current(Learner $learner): ?Learner
    {
        for ($hops = 0; $hops < 10 && $learner->status === LearnerStatus::Merged && $learner->merged_into_id !== null; $hops++) {
            $next = Learner::query()->find($learner->merged_into_id);
            if ($next === null) {
                return null;
            }
            $learner = $next;
        }

        return $learner->status === LearnerStatus::Active ? $learner : null;
    }

    /** @param list<MatchReason> $reasons */
    private static function rank(array $reasons): int
    {
        foreach ($reasons as $reason) {
            if ($reason->strength() === MatchStrength::Reference) {
                return 0;
            }
        }

        return 1;
    }
}
