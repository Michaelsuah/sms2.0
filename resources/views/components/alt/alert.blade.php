{{-- Inline message (§30.3 "clear feedback when an operation succeeds, fails, needs attention or is awaiting approval").
     type: success | warning | danger | info. Danger and warning are announced at once (role=alert). --}}
@props(['type' => 'info', 'title' => null])
@php
    $styles = [
        'success' => ['border-success-line bg-success-bg text-success-fg', 'circle-check', 'status'],
        'warning' => ['border-warning-line bg-warning-bg text-warning-fg', 'triangle-alert', 'alert'],
        'danger' => ['border-danger-line bg-danger-bg text-danger-fg', 'circle-alert', 'alert'],
        'info' => ['border-info-line bg-info-bg text-info-fg', 'info', 'status'],
    ];
    [$class, $icon, $role] = $styles[$type] ?? $styles['info'];
@endphp
<div role="{{ $role }}" data-alert="{{ $type }}" {{ $attributes->merge(['class' => "flex gap-3 rounded-control border-l-4 p-4 {$class}"]) }}>
    <x-alt.icon :name="$icon" size="1.5rem" class="mt-0.5" />
    <div class="min-w-0 text-base">
        @if ($title)<p class="font-semibold">{{ $title }}</p>@endif
        <div class="text-ink">{{ $slot }}</div>
    </div>
</div>
