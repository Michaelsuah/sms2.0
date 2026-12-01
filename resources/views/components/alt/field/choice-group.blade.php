{{-- Checkbox or radio group in a fieldset with a legend. type: checkbox | radio. options: [value => label]. --}}
@props(['name', 'label', 'options' => [], 'type' => 'radio', 'help' => null, 'required' => false, 'id' => null, 'selected' => []])
@php
    $id ??= str_replace(['.', '[', ']'], ['-', '-', ''], $name);
    $errorKey = $attributes->wire('model')->value() ?: $name;
    $invalid = $errors->has($errorKey);
    $selected = array_map('strval', (array) $selected);
@endphp
<x-alt.field as="fieldset" :id="$id" :label="$label" :help="$help" :error-key="$errorKey" :required="$required"
    :aria-describedby="trim(($help ? $id.'-help ' : '').($invalid ? $id.'-error' : '')) ?: null">
    <div class="flex flex-col gap-1">
        @foreach ($options as $value => $text)
            <label for="{{ $id }}-{{ $loop->index }}" class="flex min-h-touch cursor-pointer items-center gap-3 rounded-control px-2 hover:bg-neutral-bg">
                <input id="{{ $id }}-{{ $loop->index }}" type="{{ $type === 'checkbox' ? 'checkbox' : 'radio' }}"
                       name="{{ $type === 'checkbox' ? $name.'[]' : $name }}" value="{{ $value }}" @checked(in_array((string) $value, $selected, true))
                       @if ($invalid) aria-invalid="true" @endif
                       {{ $attributes->merge(['class' => 'size-6 shrink-0 border-2 border-line-strong accent-brand-700 '.($type === 'checkbox' ? 'rounded' : 'rounded-full')]) }}>
                <span class="text-base text-ink">{{ $text }}</span>
            </label>
        @endforeach
    </div>
</x-alt.field>
