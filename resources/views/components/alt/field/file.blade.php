{{-- File upload with the limits stated in words (§30.3). accept: list of extensions; maxKb: the server limit. The
     server validates type and size again and stores through the file storage abstraction (Prompt 04); this component
     only helps the person choose a suitable file. --}}
@props(['name', 'label', 'accept' => [], 'maxKb' => 5120, 'help' => null, 'required' => false, 'id' => null, 'multiple' => false])
@php
    $id ??= str_replace(['.', '[', ']'], ['-', '-', ''], $name);
    $errorKey = $attributes->wire('model')->value() ?: $name;
    $invalid = $errors->has($errorKey);
    $size = $maxKb >= 1024 ? rtrim(rtrim(number_format($maxKb / 1024, 1), '0'), '.').' MB' : $maxKb.' KB';
    $types = $accept === [] ? null : strtoupper(implode(', ', $accept));
    $limits = trim(($types ? "Allowed: {$types}. " : '')."Largest size: {$size}.");
    $helpText = trim(($help ? $help.' ' : '').$limits);
    $describedBy = trim("{$id}-help ".($invalid ? "{$id}-error" : ''));
@endphp
<x-alt.field :id="$id" :label="$label" :help="$helpText" :error-key="$errorKey" :required="$required">
    <input id="{{ $id }}" name="{{ $name }}" type="file" @if ($multiple) multiple @endif
           @if ($accept !== []) accept="{{ implode(',', array_map(fn ($e) => '.'.ltrim($e, '.'), $accept)) }}" @endif
           @if ($required) required aria-required="true" @endif @if ($invalid) aria-invalid="true" @endif aria-describedby="{{ $describedBy }}"
           data-max-kb="{{ $maxKb }}"
           {{ $attributes->merge(['class' => 'block w-full min-h-touch rounded-control border-2 border-dashed border-line-strong bg-surface p-2 text-base file:mr-3 file:min-h-10 file:rounded-control file:border-0 file:bg-brand-700 file:px-4 file:py-2 file:font-semibold file:text-white']) }}>
    <div wire:loading wire:target="{{ $errorKey }}" class="text-sm text-ink-muted" role="status">Uploading…</div>
</x-alt.field>
