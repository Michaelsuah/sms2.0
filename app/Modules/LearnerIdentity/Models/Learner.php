<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * One permanent learner identity in the central AfroLandTech Learner Identity Registry (§9.2.1, §10.2.2 A, D-08, D-52).
 * Holds the minimum identity data only. The Learner ID and its sequence never change and a row is never deleted.
 *
 * @property string $id
 * @property string $learner_id
 * @property int $sequence
 * @property int $join_year
 * @property string $first_name
 * @property string|null $middle_name
 * @property string $last_name
 * @property string $name_key
 * @property string $surname_key
 * @property CarbonImmutable $date_of_birth
 * @property string|null $sex
 * @property LearnerStatus $status
 * @property string|null $merged_into_id
 * @property CarbonImmutable $created_at
 */
final class Learner extends CentralModel
{
    protected $table = 'learners';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'immutable_date', 'status' => LearnerStatus::class, 'sequence' => 'integer', 'join_year' => 'integer'];
    }

    protected static function booted(): void
    {
        self::updating(function (self $learner) {
            foreach (['learner_id', 'sequence', 'join_year'] as $field) {
                if ($learner->isDirty($field)) {
                    throw new LogicException('A Learner ID is permanent (D-08).');
                }
            }
        });
        self::deleting(fn () => throw new LogicException('Learner identities are never deleted (§10.2.2 G).'));
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.($this->middle_name !== null ? $this->middle_name.' ' : '').$this->last_name);
    }

    /** @return HasMany<LearnerRegistration, $this> */
    public function registrations(): HasMany
    {
        return $this->hasMany(LearnerRegistration::class, 'learner_id');
    }

    /** @return HasMany<LearnerNameVariation, $this> */
    public function variations(): HasMany
    {
        return $this->hasMany(LearnerNameVariation::class, 'learner_id');
    }

    /** @return HasMany<LearnerExternalId, $this> */
    public function externalIds(): HasMany
    {
        return $this->hasMany(LearnerExternalId::class, 'learner_id');
    }
}
