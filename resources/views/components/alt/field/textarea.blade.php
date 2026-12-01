@props(['name', 'label', 'help' => null, 'required' => false, 'id' => null, 'rows' => 4])
@php
    $id ??= str_replace(['.', '[', ']'], ['-', '-', ''], $name);
    $errorKey = $attributes->wire('model')->value() ?: $name;
    $invalid = $errors->has($errorKey);
    $describedBy = trim(($help ? "{$id}-help " : '').($invalid ? "{$id}-error" : ''));
@endphp
<x-alt.field :id="$id" :label="$label" :help="$help" :error-key="$errorKey" :required="$required">
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @if ($required) required aria-required="true" @endif
              @if ($invalid) aria-invalid="true" @endif @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
              {{ $attributes->merge(['class' => 'alt-control']) }}>{{ $slot }}</textarea>
</x-alt.field>
