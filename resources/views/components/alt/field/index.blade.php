{{-- Field wrapper (§30.3): visible label, "Required" marked in words, help/example text, and the error in simple
     language next to the field. Inputs inside get the ids below through the props passed by each x-alt.field.*.
     errorKey is the validation key (the wire:model name in Livewire, the input name in a plain form). --}}
@props(['id', 'label', 'help' => null, 'errorKey' => null, 'required' => false, 'as' => 'div', 'labelFor' => true])
@php
    $key = $errorKey ?? $id;
    $message = $errors->first($key);
@endphp
<{{ $as }} {{ $attributes->merge(['class' => 'space-y-1']) }} data-field="{{ $key }}">
    @if ($as === 'fieldset')
        <legend class="mb-1 text-base font-semibold text-ink">{{ $label }}@if ($required) <span class="text-sm font-medium text-danger-fg">(required)</span>@endif</legend>
    @else
        <label @if ($labelFor) for="{{ $id }}" @endif class="block text-base font-semibold text-ink">{{ $label }}@if ($required) <span class="text-sm font-medium text-danger-fg">(required)</span>@endif</label>
    @endif
    @if ($help)<p id="{{ $id }}-help" class="text-sm text-ink-muted">{{ $help }}</p>@endif
    {{ $slot }}
    @if ($message !== '')
        <p id="{{ $id }}-error" class="flex items-start gap-1 text-sm font-semibold text-danger-fg" data-field-error>
            <x-alt.icon name="circle-alert" size="1.1em" class="mt-0.5" /><span>{{ $message }}</span>
        </p>
    @endif
</{{ $as }}>
