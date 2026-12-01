{{-- Status pill: icon + text, never colour alone (§30.5). status: success | warning | danger | info | neutral. --}}
@props(['status' => 'neutral', 'icon' => null])
@php
    $styles = [
        'success' => ['border-success-line bg-success-bg text-success-fg', 'circle-check'],
        'warning' => ['border-warning-line bg-warning-bg text-warning-fg', 'triangle-alert'],
        'danger' => ['border-danger-line bg-danger-bg text-danger-fg', 'circle-x'],
        'info' => ['border-info-line bg-info-bg text-info-fg', 'info'],
        'neutral' => ['border-neutral-line bg-neutral-bg text-neutral-fg', 'circle-dot'],
    ];
    [$class, $defaultIcon] = $styles[$status] ?? $styles['neutral'];
@endphp
<span data-status="{{ $status }}" {{ $attributes->merge(['class' => "inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-sm font-semibold {$class}"]) }}>
    <x-alt.icon :name="$icon ?? $defaultIcon" size="1em" /><span>{{ $slot }}</span>
</span>
