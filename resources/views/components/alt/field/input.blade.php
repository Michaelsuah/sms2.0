{{-- Text-like input. <x-alt.field.input name="email" label="Email address" type="email" wire:model="email" required /> --}}
@props(['name', 'label', 'type' => 'text', 'help' => null, 'required' => false, 'id' => null])
@php
    $id ??= str_replace(['.', '[', ']'], ['-', '-', ''], $name);
    $errorKey = $attributes->wire('model')->value() ?: $name;
    $invalid = $errors->has($errorKey);
    $describedBy = trim(($help ? "{$id}-help " : '').($invalid ? "{$id}-error" : ''));
@endphp
<x-alt.field :id="$id" :label="$label" :help="$help" :error-key="$errorKey" :required="$required">
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" @if ($required) required aria-required="true" @endif
           @if ($invalid) aria-invalid="true" @endif @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
           {{ $attributes->merge(['class' => 'alt-control']) }}>
</x-alt.field>
