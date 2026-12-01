{{-- Single checkbox with its label beside it (large touch area). --}}
@props(['name', 'label', 'help' => null, 'id' => null, 'value' => '1'])
@php
    $id ??= str_replace(['.', '[', ']'], ['-', '-', ''], $name);
    $errorKey = $attributes->wire('model')->value() ?: $name;
    $invalid = $errors->has($errorKey);
@endphp
<div class="space-y-1" data-field="{{ $errorKey }}">
    <label for="{{ $id }}" class="flex min-h-touch cursor-pointer items-start gap-3 py-2">
        <input id="{{ $id }}" name="{{ $name }}" type="checkbox" value="{{ $value }}" @if ($invalid) aria-invalid="true" @endif
               @if ($help || $invalid) aria-describedby="{{ trim(($help ? "{$id}-help " : '').($invalid ? "{$id}-error" : '')) }}" @endif
               {{ $attributes->merge(['class' => 'mt-0.5 size-6 shrink-0 rounded border-2 border-line-strong accent-brand-700']) }}>
        <span class="text-base text-ink">{{ $label }}</span>
    </label>
    @if ($help)<p id="{{ $id }}-help" class="pl-9 text-sm text-ink-muted">{{ $help }}</p>@endif
    @error($errorKey)<p id="{{ $id }}-error" class="flex gap-1 pl-9 text-sm font-semibold text-danger-fg" data-field-error><x-alt.icon name="circle-alert" size="1.1em" class="mt-0.5" /><span>{{ $message }}</span></p>@enderror
</div>
