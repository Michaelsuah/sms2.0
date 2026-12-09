{{-- One school-defined field (§10.2.1). $field: CustomFieldDefinition; $model: the wire:model path. --}}
@php($type = $field->type->value)
@php($name = 'custom.'.$field->key)
@if ($type === 'long_text')
    <x-alt.field.textarea :name="$name" :label="$field->label" :help="$field->help_text" :required="$field->required" wire:model="{{ $model }}" rows="3" />
@elseif ($type === 'select')
    <x-alt.field.select :name="$name" :label="$field->label" :help="$field->help_text" :required="$field->required" :options="array_combine($field->options ?? [], $field->options ?? [])" wire:model="{{ $model }}" />
@elseif ($type === 'multi_select')
    <fieldset class="space-y-1" data-field="{{ $name }}">
        <legend class="text-sm font-semibold">{{ $field->label }}@if ($field->required) <span class="text-danger-fg">(required)</span>@endif</legend>
        @if ($field->help_text)<p class="text-sm text-ink-muted">{{ $field->help_text }}</p>@endif
        @foreach ($field->options ?? [] as $option)
            <label class="flex min-h-touch items-center gap-2"><input type="checkbox" value="{{ $option }}" wire:model="{{ $model }}" /> {{ $option }}</label>
        @endforeach
        @error($name)<p class="text-sm text-danger-fg">{{ $message }}</p>@enderror
    </fieldset>
@elseif ($type === 'yes_no')
    <x-alt.field.select :name="$name" :label="$field->label" :help="$field->help_text" :required="$field->required" :options="['1' => 'Yes', '0' => 'No']" wire:model="{{ $model }}" />
@elseif ($type === 'date')
    <x-alt.field.date :name="$name" :label="$field->label" :help="$field->help_text" :required="$field->required" wire:model="{{ $model }}" />
@else
    <x-alt.field.input :name="$name" :label="$field->label" :help="$field->help_text" :required="$field->required"
        :type="['number' => 'number', 'phone' => 'tel', 'email' => 'email'][$type] ?? 'text'" wire:model="{{ $model }}" />
@endif
