{{-- Summary statistic (§30.2 "summary cards and key statistics"). The value is pre-formatted text from a service. --}}
@props(['label', 'value', 'icon' => null, 'hint' => null, 'href' => null])
@php($href = \App\View\SafeUrl::href($href))
<div {{ $attributes->merge(['class' => 'relative flex items-start gap-3 rounded-card border border-line bg-surface p-4 shadow-card']) }}>
    @if ($icon)
        <span class="flex size-10 shrink-0 items-center justify-center rounded-control bg-brand-50 text-brand-700"><x-alt.icon :name="$icon" size="1.5rem" /></span>
    @endif
    <div class="min-w-0">
        <p class="text-sm font-medium text-ink-muted">{{ $label }}</p>
        <p class="text-2xl font-bold tabular-nums text-ink">{{ $value }}</p>
        @if ($hint)<p class="text-sm text-ink-muted">{{ $hint }}</p>@endif
        @if ($href)<a href="{{ $href }}" class="alt-link text-sm after:absolute after:inset-0">View details<span class="sr-only">: {{ $label }}</span></a>@endif
    </div>
</div>
