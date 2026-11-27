<?php

declare(strict_types=1);

namespace App\Support\Reporting;

/**
 * The level of an export, a required choice for every caller (D-59, §17.3, §17.4).
 *
 * - School: one school's own data, inside that school's resolved context.
 * - Platform: AfroLandTech-internal operational data (subscriptions, tenants, devices) for platform roles. Never
 *   counts of persons by geography; those are AboveSchool (Q-064).
 * - AboveSchool: district, county, national or multi-school figures. Must pass the D-59 suppression filter.
 */
enum ReportLevel: string
{
    case School = 'school';
    case Platform = 'platform';
    case AboveSchool = 'above_school';
}
