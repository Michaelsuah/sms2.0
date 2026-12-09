<?php

declare(strict_types=1);

namespace App\Modules\Students\CustomFields;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Actions\StudentRefused;
use App\Modules\Students\Support\LiberianPhone;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * School-defined form fields for students and applicants (§10.2.1; STU-03; ADR 0021 §10). Core fields stay relational;
 * these extra fields live in custom_field_definitions / custom_field_values of the school's own database. Every value
 * is validated on the server, on every save, against the CURRENT definition.
 */
final class CustomFields
{
    public const MAX_FIELDS_PER_SCOPE = 40;

    public function __construct(
        private readonly StudentAuthority $authority,
        private readonly AuditLogger $audit,
    ) {}

    /** @return Collection<int, CustomFieldDefinition> active fields of a scope, in form order */
    public function active(string $scope): Collection
    {
        return CustomFieldDefinition::query()->where('scope', $scope)->where('active', true)->orderBy('position')->orderBy('label')->get();
    }

    /**
     * @param  list<string>  $options
     * @param  array<string, mixed>  $validation  max_length, min, max
     */
    public function define(?Identity $actor, string $scope, string $label, string $type, bool $required, array $options = [], array $validation = [], ?string $helpText = null): CustomFieldDefinition
    {
        $this->authority->require($actor, StudentAuthority::CONFIGURE);
        $fieldType = CustomFieldType::tryFrom($type);
        [$label, $options, $validation, $helpText] = $this->validDefinition($scope, $label, $fieldType, $options, $validation, $helpText);
        if (CustomFieldDefinition::query()->where('scope', $scope)->count() >= self::MAX_FIELDS_PER_SCOPE) {
            throw new StudentRefused('A form can have at most '.self::MAX_FIELDS_PER_SCOPE.' extra fields.');
        }
        $key = $this->uniqueKey($scope, $label);

        $definition = CustomFieldDefinition::query()->create([
            'scope' => $scope, 'key' => $key, 'label' => $label, 'help_text' => $helpText, 'type' => $fieldType, 'required' => $required,
            'position' => (int) CustomFieldDefinition::query()->where('scope', $scope)->max('position') + 1,
            'options' => $options === [] ? null : $options, 'validation' => $validation === [] ? null : $validation, 'active' => true,
        ]);
        $this->audit->record('custom_fields.defined', $definition, after: ['scope' => $scope, 'key' => $key, 'type' => $type, 'required' => $required], domain: AuditDomain::School);

        return $definition;
    }

    /**
     * Changes the label, help text, required flag, options and limits. The key and type never change once a value exists.
     *
     * @param  list<string>  $options
     * @param  array<string, mixed>  $validation  max_length, min, max
     */
    public function update(?Identity $actor, CustomFieldDefinition $definition, string $label, bool $required, array $options = [], array $validation = [], ?string $helpText = null, ?string $type = null): void
    {
        $this->authority->require($actor, StudentAuthority::CONFIGURE);
        $fieldType = $type === null ? $definition->type : CustomFieldType::tryFrom($type);
        if ($fieldType !== $definition->type && CustomFieldValue::query()->where('definition_id', $definition->id)->exists()) {
            throw new StudentRefused('The kind of field cannot change once values have been saved. Retire it and add a new field instead.');
        }
        [$label, $options, $validation, $helpText] = $this->validDefinition($definition->scope, $label, $fieldType, $options, $validation, $helpText);
        $removed = array_values(array_diff($definition->options ?? [], $options));
        if ($removed !== [] && $this->optionInUse($definition, $removed)) {
            throw new StudentRefused('A choice that is already used by a saved record cannot be removed.');
        }
        $definition->forceFill(['label' => $label, 'help_text' => $helpText, 'type' => $fieldType, 'required' => $required,
            'options' => $options === [] ? null : $options, 'validation' => $validation === [] ? null : $validation])->save();
        $this->audit->record('custom_fields.updated', $definition, after: ['required' => $required, 'type' => $fieldType?->value], domain: AuditDomain::School);
    }

    public function retire(?Identity $actor, CustomFieldDefinition $definition): void
    {
        $this->authority->require($actor, StudentAuthority::CONFIGURE);
        $definition->forceFill(['active' => false])->save();
        $this->audit->record('custom_fields.retired', $definition, domain: AuditDomain::School);
    }

    public function restore(?Identity $actor, CustomFieldDefinition $definition): void
    {
        $this->authority->require($actor, StudentAuthority::CONFIGURE);
        $definition->forceFill(['active' => true])->save();
        $this->audit->record('custom_fields.restored', $definition, domain: AuditDomain::School);
    }

    /** @param list<string> $orderedIds */
    public function reorder(?Identity $actor, string $scope, array $orderedIds): void
    {
        $this->authority->require($actor, StudentAuthority::CONFIGURE);
        DB::connection('tenant')->transaction(function () use ($scope, $orderedIds) {
            foreach ($orderedIds as $position => $id) {
                CustomFieldDefinition::query()->where('scope', $scope)->whereKey($id)->update(['position' => $position + 1]);
            }
        });
    }

    /**
     * Validates submitted values against the active fields of the scope. Returns typed values keyed by definition id.
     * Throws StudentRefused with errors keyed "custom.<key>".
     *
     * @param  array<string, mixed>  $input  key => submitted value
     * @return array<string, array{definition: CustomFieldDefinition, value: mixed}>
     */
    public function validate(string $scope, array $input): array
    {
        $errors = [];
        $clean = [];
        foreach ($this->active($scope) as $definition) {
            $raw = $input[$definition->key] ?? null;
            // "No" (false) is an answer, not an empty value.
            if ($raw === null || $raw === '' || $raw === []) {
                if ($definition->required) {
                    $errors['custom.'.$definition->key] = 'Enter '.mb_strtolower($definition->label).'.';
                }
                $clean[$definition->id] = ['definition' => $definition, 'value' => null];

                continue;
            }
            [$value, $error] = $this->typed($definition, $raw);
            if ($error !== null) {
                $errors['custom.'.$definition->key] = $error;

                continue;
            }
            $clean[$definition->id] = ['definition' => $definition, 'value' => $value];
        }
        if ($errors !== []) {
            throw StudentRefused::fields($errors);
        }

        return $clean;
    }

    /**
     * Saves validated values for an owner inside the caller's transaction.
     *
     * @param  array<string, array{definition: CustomFieldDefinition, value: mixed}>  $values
     */
    public function save(string $ownerType, string $ownerId, array $values): void
    {
        foreach ($values as $definitionId => ['definition' => $definition, 'value' => $value]) {
            $row = CustomFieldValue::query()->firstOrNew(['definition_id' => $definitionId, 'owner_type' => $ownerType, 'owner_id' => $ownerId]);
            $row->forceFill(['value_text' => null, 'value_number' => null, 'value_date' => null, 'value_bool' => null, 'value_json' => null]);
            if ($value !== null) {
                $row->setAttribute($definition->type->column(), $value);
            }
            $row->save();
        }
    }

    /**
     * Values of an owner keyed by field key, for display and form filling.
     *
     * @return array<string, mixed>
     */
    public function valuesOf(string $ownerType, string $ownerId): array
    {
        $out = [];
        $rows = CustomFieldValue::query()->where('owner_type', $ownerType)->where('owner_id', $ownerId)->get()->keyBy('definition_id');
        foreach (CustomFieldDefinition::query()->whereIn('id', $rows->keys())->get() as $definition) {
            $row = $rows[$definition->id];
            $value = $row->getAttribute($definition->type->column());
            $out[$definition->key] = $value instanceof CarbonImmutable ? $value->toDateString() : $value;
        }

        return $out;
    }

    /** @return array{0: mixed, 1: string|null} */
    private function typed(CustomFieldDefinition $definition, mixed $raw): array
    {
        $rules = $definition->validation ?? [];
        $label = $definition->label;

        return match ($definition->type) {
            CustomFieldType::Text, CustomFieldType::LongText => (function () use ($raw, $rules, $label, $definition) {
                if (! is_string($raw)) {
                    return [null, "Enter text for {$label}."];
                }
                $value = trim($raw);
                $max = (int) ($rules['max_length'] ?? ($definition->type === CustomFieldType::Text ? 191 : 2000));

                return mb_strlen($value) > $max ? [null, "{$label} can be at most {$max} characters."] : [$value, null];
            })(),
            CustomFieldType::Number => (function () use ($raw, $rules, $label) {
                $value = is_string($raw) ? trim($raw) : $raw;
                if (! is_numeric($value) || preg_match('/^-?\d{1,14}(\.\d{1,4})?$/', (string) $value) !== 1) {
                    return [null, "{$label} must be a number (up to 4 decimal places)."];
                }
                if (isset($rules['min']) && (float) $value < (float) $rules['min']) {
                    return [null, "{$label} must be at least {$rules['min']}."];
                }
                if (isset($rules['max']) && (float) $value > (float) $rules['max']) {
                    return [null, "{$label} must be at most {$rules['max']}."];
                }

                return [(string) $value, null];
            })(),
            CustomFieldType::Date => (function () use ($raw, $label) {
                if (! is_string($raw) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) !== 1 || ! checkdate((int) substr($raw, 5, 2), (int) substr($raw, 8, 2), (int) substr($raw, 0, 4))) {
                    return [null, "{$label} must be a date."];
                }

                return [$raw, null];
            })(),
            CustomFieldType::Select => in_array($raw, $definition->options ?? [], true) ? [$raw, null] : [null, "Choose one of the listed values for {$label}."],
            CustomFieldType::MultiSelect => is_array($raw) && $raw !== [] && array_diff($raw, $definition->options ?? []) === []
                ? [array_values(array_unique(array_map('strval', $raw))), null] : [null, "Choose from the listed values for {$label}."],
            CustomFieldType::YesNo => is_bool($raw) || in_array($raw, ['1', '0', 1, 0], true) ? [(bool) $raw, null] : [null, "Answer yes or no for {$label}."],
            CustomFieldType::Phone => is_string($raw) && ($phone = LiberianPhone::normalize($raw)) !== null ? [$phone, null] : [null, LiberianPhone::message()],
            CustomFieldType::Email => is_string($raw) && filter_var(trim($raw), FILTER_VALIDATE_EMAIL) !== false && mb_strlen(trim($raw)) <= 191
                ? [mb_strtolower(trim($raw)), null] : [null, "Enter a valid email address for {$label}."],
        };
    }

    /**
     * @param  list<string>  $options
     * @param  array<string, mixed>  $validation
     * @return array{0: string, 1: list<string>, 2: array<string, int|float>, 3: string|null}
     */
    private function validDefinition(string $scope, string $label, ?CustomFieldType $type, array $options, array $validation, ?string $helpText): array
    {
        $errors = [];
        $label = trim((string) preg_replace('/\s+/', ' ', $label));
        if (! array_key_exists($scope, CustomFieldDefinition::SCOPES)) {
            $errors['scope'] = 'Choose the student record or the application form.';
        }
        if ($label === '' || mb_strlen($label) > 80) {
            $errors['label'] = 'Give the field a name of up to 80 characters.';
        }
        if ($type === null) {
            $errors['type'] = 'Choose what kind of field this is.';
        }
        $options = array_values(array_unique(array_filter(array_map(fn ($o) => trim((string) $o), $options), fn (string $o) => $o !== '')));
        if ($type !== null && $type->hasOptions() && (count($options) < 2 || count($options) > 50)) {
            $errors['options'] = 'List between 2 and 50 choices, one per line.';
        }
        foreach ($options as $option) {
            if (mb_strlen($option) > 80) {
                $errors['options'] = 'Each choice can be at most 80 characters.';
            }
        }
        $clean = [];
        foreach (['max_length', 'min', 'max'] as $rule) {
            if (isset($validation[$rule]) && $validation[$rule] !== '') {
                if (! is_numeric($validation[$rule])) {
                    $errors['validation'] = 'Limits must be numbers.';

                    continue;
                }
                $clean[$rule] = $rule === 'max_length' ? max(1, min(2000, (int) $validation[$rule])) : (float) $validation[$rule];
            }
        }
        if (isset($clean['min'], $clean['max']) && $clean['min'] > $clean['max']) {
            $errors['validation'] = 'The lowest value must not be above the highest.';
        }
        $helpText = $helpText === null || trim($helpText) === '' ? null : mb_substr(trim($helpText), 0, 191);
        if ($errors !== []) {
            throw StudentRefused::fields($errors);
        }

        return [$label, $type !== null && $type->hasOptions() ? $options : [], $clean, $helpText];
    }

    private function uniqueKey(string $scope, string $label): string
    {
        $base = mb_substr(trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($label)), '_'), 0, 40) ?: 'field';
        $key = $base;
        for ($i = 2; CustomFieldDefinition::query()->where('scope', $scope)->where('key', $key)->exists(); $i++) {
            $key = $base.'_'.$i;
        }

        return $key;
    }

    /** @param list<string> $removed */
    private function optionInUse(CustomFieldDefinition $definition, array $removed): bool
    {
        $values = CustomFieldValue::query()->where('definition_id', $definition->id)->get();
        foreach ($values as $value) {
            $used = $definition->type === CustomFieldType::MultiSelect ? ($value->value_json ?? []) : [$value->value_text];
            if (array_intersect($used, $removed) !== []) {
                return true;
            }
        }

        return false;
    }
}
