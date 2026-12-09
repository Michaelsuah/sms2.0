<?php

declare(strict_types=1);

namespace App\Modules\Students\CustomFields;

use App\Support\Database\TenantModel;

/**
 * A field the school added to its student or application form (§10.2.1; STU-03). Scoped to this school's database.
 * The key and type are permanent once values exist; a removed field is retired so its values stay readable.
 *
 * @property string $id
 * @property string $scope student | applicant
 * @property string $key
 * @property string $label
 * @property string|null $help_text
 * @property CustomFieldType $type
 * @property bool $required
 * @property int $position
 * @property list<string>|null $options
 * @property array{max_length?: int, min?: int|float, max?: int|float}|null $validation
 * @property bool $active
 */
final class CustomFieldDefinition extends TenantModel
{
    public const SCOPES = ['student' => 'Student record', 'applicant' => 'Application form'];

    protected $table = 'custom_field_definitions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => CustomFieldType::class, 'required' => 'boolean', 'active' => 'boolean', 'options' => 'array', 'validation' => 'array', 'position' => 'integer'];
    }

    protected static function booted(): void
    {
        self::deleting(fn () => throw new \LogicException('Form fields are retired, never deleted, so their values stay readable.'));
    }
}
