<?php

declare(strict_types=1);

namespace App\Modules\Guardians\Models;

use App\Support\Database\TenantModel;

/**
 * A link between a student and a guardian, with the relationship and whether this guardian is the primary contact
 * (one per student).
 *
 * @property string $id
 * @property string $student_id
 * @property string $guardian_id
 * @property string $relationship
 * @property bool $is_primary
 */
final class StudentGuardian extends TenantModel
{
    public const RELATIONSHIPS = [
        'mother' => 'Mother', 'father' => 'Father', 'guardian' => 'Guardian', 'grandparent' => 'Grandparent',
        'aunt_uncle' => 'Aunt or uncle', 'sibling' => 'Brother or sister', 'other' => 'Other relative or carer',
    ];

    protected $table = 'student_guardians';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }
}
