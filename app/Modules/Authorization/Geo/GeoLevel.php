<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Geo;

/** Governance assignment levels (§8.6.4): Principal of a school, DEO of a district, County Education Officer, Ministry. */
enum GeoLevel: string
{
    case School = 'school';
    case District = 'district';
    case County = 'county';
    case National = 'national';
}
