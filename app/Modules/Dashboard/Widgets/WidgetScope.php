<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Widgets;

/**
 * The assignment or geographic scope a widget needs besides its permission (§16.2, §16.4, §30.2 "Dashboard data
 * and actions always respect RBAC, assignments, geographic scope, feature state"). Checked by WidgetVisibility;
 * fails closed (no assignment, no geographic assignment, no verified guardian link → hidden).
 */
enum WidgetScope: string
{
    case None = 'none';
    case ClassSubjectAssignment = 'class_subject_assignment';
    case ClassSponsorAssignment = 'class_sponsor_assignment';
    case GeoDistrict = 'geo_district';
    case GeoCounty = 'geo_county';
    case GeoNational = 'geo_national';
    case OwnRecords = 'own_records';
    case LinkedStudents = 'linked_students';
}
