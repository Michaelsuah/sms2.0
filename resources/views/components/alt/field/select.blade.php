{{-- Native select for short lists. options: [value => label]. For long lists (> 15) use x-alt.field.select-search. --}}
@props(['name', 'label', 'options' => [], 'placeholder' => 'Choose one', 'help' => null, 'required' => false, 'id' => null, 'selected' => null])
@php
    $id ??= str_replace(['.', '[', ']'], ['-', '-', ''], $name);
    $errorKey = $attributes->wire('model')->value() ?: $name;
    $invalid = $errors->has($errorKey);
    $describedBy = trim(($help ? "{$id}-help " : '').($invalid ? "{$id}-error" : ''));
@endphp
<x-alt.field :id="$id" :label="$label" :help="$help" :error-key="$errorKey" :required="$required">
    <select id="{{ $id }}" name="{{ $name }}" @if ($required) required aria-required="true" @endif
            @if ($invalid) aria-invalid="true" @endif @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->merge(['class' => 'alt-control']) }}>
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach ($options as $value => $text)
            <option value="{{ $value }}" @selected((string) $selected === (string) $value)>{{ $text }}</option>
        @endforeach
    </select>
</x-alt.field>
