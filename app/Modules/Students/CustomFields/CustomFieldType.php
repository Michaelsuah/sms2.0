<?php

declare(strict_types=1);

namespace App\Modules\Students\CustomFields;

/** The kinds of school-defined fields (§10.2.1), each stored in one typed column of custom_field_values. */
enum CustomFieldType: string
{
    case Text = 'text';
    case LongText = 'long_text';
    case Number = 'number';
    case Date = 'date';
    case Select = 'select';
    case MultiSelect = 'multi_select';
    case YesNo = 'yes_no';
    case Phone = 'phone';
    case Email = 'email';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Short text',
            self::LongText => 'Long text',
            self::Number => 'Number',
            self::Date => 'Date',
            self::Select => 'Choose one from a list',
            self::MultiSelect => 'Choose several from a list',
            self::YesNo => 'Yes or no',
            self::Phone => 'Phone number',
            self::Email => 'Email address',
        };
    }

    public function column(): string
    {
        return match ($this) {
            self::Number => 'value_number',
            self::Date => 'value_date',
            self::YesNo => 'value_bool',
            self::MultiSelect => 'value_json',
            default => 'value_text',
        };
    }

    public function hasOptions(): bool
    {
        return $this === self::Select || $this === self::MultiSelect;
    }
}
