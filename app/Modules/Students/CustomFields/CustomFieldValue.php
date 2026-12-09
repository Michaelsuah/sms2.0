<?php

declare(strict_types=1);

namespace App\Modules\Students\CustomFields;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;

/**
 * One value of a school-defined field for a student or applicant, in the typed column of its field type (§10.2.1).
 *
 * @property string $id
 * @property string $definition_id
 * @property string $owner_type student | applicant
 * @property string $owner_id
 * @property string|null $value_text
 * @property string|null $value_number
 * @property CarbonImmutable|null $value_date
 * @property bool|null $value_bool
 * @property list<string>|null $value_json
 */
final class CustomFieldValue extends TenantModel
{
    protected $table = 'custom_field_values';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value_date' => 'immutable_date', 'value_bool' => 'boolean', 'value_json' => 'array'];
    }
}
