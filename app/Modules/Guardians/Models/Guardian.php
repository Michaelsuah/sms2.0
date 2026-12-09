<?php

declare(strict_types=1);

namespace App\Modules\Guardians\Models;

use App\Modules\Students\Models\Student;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A parent or guardian (§10.2 Parent/Guardian Management; STU-01). Linked to one or more students. Portal access is
 * enabled later (Prompt 29). Phones are stored in E.164. School database only.
 *
 * @property string $id
 * @property string $first_name
 * @property string $last_name
 * @property string $phone
 * @property string|null $alt_phone
 * @property string|null $email
 * @property string|null $address
 */
final class Guardian extends TenantModel
{
    protected $table = 'guardians';

    protected $guarded = ['id'];

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /** @return BelongsToMany<Student, $this> */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_guardians', 'guardian_id', 'student_id')
            ->withPivot(['id', 'relationship', 'is_primary'])->withTimestamps();
    }
}
