<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Runtime;

/**
 * Per-school activation states (D-66, §8.7.4 Table 12):
 *   Active     new transactions allowed; full access; background jobs running.
 *   Scheduled  not yet (activation at a future time); nothing runs.
 *   Read-only  new transactions blocked; view, print and export by authorized users; jobs stopped except retention and export.
 *   Inactive   blocked and hidden from menus; records preserved untouched; authorized export on request; jobs stopped.
 * No row in tenant_feature_states means Inactive.
 */
enum FeatureState: string
{
    case Active = 'active';
    case Scheduled = 'scheduled';
    case ReadOnly = 'read_only';
    case Inactive = 'inactive';

    /** Ordering used to combine conditions: the effective state is the most restrictive one. */
    public function rank(): int
    {
        return match ($this) {
            self::Active => 2,
            self::ReadOnly => 1,
            self::Scheduled, self::Inactive => 0,
        };
    }

    /** The runtime meaning: Scheduled is "not yet", i.e. Inactive for every request and job. */
    public function effective(): self
    {
        return $this === self::Scheduled ? self::Inactive : $this;
    }

    public static function mostRestrictive(self ...$states): self
    {
        $result = self::Active;
        foreach ($states as $state) {
            if ($state->effective()->rank() < $result->rank()) {
                $result = $state->effective();
            }
        }

        return $result;
    }

    public function permits(FeatureAction $action): bool
    {
        return match ($this->effective()) {
            self::Active => true,
            self::ReadOnly => $action !== FeatureAction::Write,
            default => $action === FeatureAction::ArchiveExport,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Scheduled => 'Scheduled',
            self::ReadOnly => 'Read-only',
            self::Inactive => 'Inactive',
        };
    }
}
