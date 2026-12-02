<?php

declare(strict_types=1);

namespace App\Modules\Registry\Models;

use App\Modules\Authorization\Geo\GeoLevel;

/** Governance assignment roles (§8.6.1, §8.6.4, D-02) and the registry level each one covers. */
enum GovernanceRole: string
{
    case Principal = 'principal';
    case Deo = 'deo';
    case CountyOfficer = 'county_officer';
    case Ministry = 'ministry';

    public function level(): GeoLevel
    {
        return match ($this) {
            self::Principal => GeoLevel::School,
            self::Deo => GeoLevel::District,
            self::CountyOfficer => GeoLevel::County,
            self::Ministry => GeoLevel::National,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Principal => 'Principal',
            self::Deo => 'District Education Officer',
            self::CountyOfficer => 'County Education Officer',
            self::Ministry => 'Ministry-level administrator',
        };
    }

    /**
     * The role whose holder may be given temporary ACTING scope at this level (§8.6.4 "the next-level officer can be
     * granted temporary acting scope"). Ministry has no next level, so no acting Ministry scope exists.
     */
    public function actingCoveredBy(): ?self
    {
        return match ($this) {
            self::Principal => self::Deo,
            self::Deo => self::CountyOfficer,
            self::CountyOfficer => self::Ministry,
            self::Ministry => null,
        };
    }

    /** D-70: Ministry-level roles need the written authorization reference (EV-06). */
    public function needsAuthorizationReference(): bool
    {
        return $this === self::Ministry;
    }
}
