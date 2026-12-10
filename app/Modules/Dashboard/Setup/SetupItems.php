<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Setup;

/**
 * The guided-setup steps for a new school, in order (§30.3: "school profile, academic year and structure, classes
 * and subjects, staff, grading and promotion rules, fees, users"). Keys are permanent. Each owning prompt sets
 * $route when it adds the screen and calls SetupChecklist::complete() when the school finishes the step.
 */
final class SetupItems
{
    /** @return list<SetupItem> */
    public static function all(): array
    {
        return [
            new SetupItem('school_profile', 'School profile', 'Check your school\'s name, address, contacts and logo.', 'profile.request_change', 'school.profile', 12),
            new SetupItem('academic_structure', 'Academic year and structure', 'Set the school year and how it is divided (for example semesters and periods).', 'academic.structure_manage', 'school.academic.years', 15),
            new SetupItem('classes_subjects', 'Classes and subjects', 'Add your classes and the subjects taught in each class.', 'classes.manage', 'school.classes.index', 17),
            new SetupItem('staff', 'Staff', 'Add your teachers and other staff, and choose each Class Sponsor.', 'staff.manage', 'school.staff.index', 17),
            new SetupItem('grading_promotion', 'Grading and promotion rules', 'Set how grades are calculated and who moves to the next class.', 'academic.manage_rules', null, 20),
            new SetupItem('fees', 'Fees', 'Set your fees and the currency for each one (LRD or USD).', 'finance.fees_manage', null, 23),
            new SetupItem('users', 'User accounts', 'Give each person their own sign-in and the right role.', 'users.manage', 'school.users', 17),
        ];
    }

    public static function find(string $key): ?SetupItem
    {
        foreach (self::all() as $item) {
            if ($item->key === $key) {
                return $item;
            }
        }

        return null;
    }
}
