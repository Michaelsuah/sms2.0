<?php

declare(strict_types=1);

namespace App\Support\Database\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * A record that is in force from effective_from to effective_to inclusive (null = still running): assignments,
 * enrolments (§10.3.1 "access always follows the active assignment"). A mid-year change ends the record and starts a
 * new one, so history is never overwritten.
 */
trait DatedRecord
{
    /** @param Builder<static> $query */
    public function scopeActiveOn(Builder $query, CarbonImmutable $day): void
    {
        $date = $day->toDateString();
        $query->where($this->qualifyColumn('effective_from'), '<=', $date)
            ->where(fn ($q) => $q->whereNull($this->qualifyColumn('effective_to'))->orWhere($this->qualifyColumn('effective_to'), '>=', $date));
    }

    /** @param Builder<static> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('effective_to'));
    }

    public function isActiveOn(CarbonImmutable $day): bool
    {
        $date = $day->toDateString();

        return $this->effective_from->toDateString() <= $date && ($this->effective_to === null || $this->effective_to->toDateString() >= $date);
    }
}
