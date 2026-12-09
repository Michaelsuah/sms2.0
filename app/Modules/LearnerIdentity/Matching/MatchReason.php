<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Matching;

/** Why the matcher listed a candidate; shown in plain words, stored as codes (never the compared values). */
enum MatchReason: string
{
    case LearnerId = 'learner_id';
    case PreviousStudentId = 'previous_student_id';
    case ExternalId = 'external_id';
    case NameAndBirthDate = 'name_and_birth_date';
    case VariationAndBirthDate = 'variation_and_birth_date';
    case SoundsAlikeAndBirthDate = 'sounds_alike_and_birth_date';

    public function strength(): MatchStrength
    {
        return match ($this) {
            self::LearnerId, self::PreviousStudentId, self::ExternalId => MatchStrength::Reference,
            default => MatchStrength::Possible,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::LearnerId => 'The Learner ID you entered',
            self::PreviousStudentId => 'The previous Student ID you entered',
            self::ExternalId => 'The external identifier you entered',
            self::NameAndBirthDate => 'Same name and date of birth',
            self::VariationAndBirthDate => 'A known other name and the same date of birth',
            self::SoundsAlikeAndBirthDate => 'A similar-sounding family name and the same date of birth',
        };
    }
}
