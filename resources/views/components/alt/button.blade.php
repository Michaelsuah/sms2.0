{{-- Button or link styled as a button (§30.3 consistent wording and placement). 44px touch target (§30.5).
     variant: primary | secondary | danger | ghost. With href it renders a link. --}}
@props(['variant' => 'primary', 'type' => 'button', 'href' => null, 'icon' => null, 'iconRight' => null, 'size' => 'md'])
@php
    $href = \App\View\SafeUrl::href($href);
    $variants = [
        'primary' => 'border-brand-700 bg-brand-700 text-white hover:bg-brand-800 hover:border-brand-800',
        'secondary' => 'border-line-strong bg-surface text-ink hover:bg-neutral-bg',
        'danger' => 'border-danger-fg bg-danger-fg text-white hover:bg-red-800 hover:border-red-800',
        'ghost' => 'border-transparent bg-transparent text-brand-700 hover:bg-brand-50',
    ];
    $sizes = ['md' => 'min-h-touch px-4 py-2 text-base', 'sm' => 'min-h-touch px-3 py-1.5 text-sm'];
    $classes = 'inline-flex items-center justify-center gap-2 rounded-control border-2 font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-60 '
        .($variants[$variant] ?? $variants['primary']).' '.($sizes[$size] ?? $sizes['md']);
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-alt.icon :name="$icon" />@endif<span>{{ $slot }}</span>@if ($iconRight)<x-alt.icon :name="$iconRight" />@endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-alt.icon :name="$icon" />@endif<span>{{ $slot }}</span>@if ($iconRight)<x-alt.icon :name="$iconRight" />@endif
    </button>
@endif
