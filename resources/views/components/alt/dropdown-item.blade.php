@props(['href' => null, 'icon' => null, 'type' => 'button'])
@php($href = \App\View\SafeUrl::href($href))
@php($classes = 'flex min-h-touch w-full items-center gap-2 px-4 py-2 text-left text-base text-ink hover:bg-neutral-bg focus-visible:bg-neutral-bg')
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>@if ($icon)<x-alt.icon :name="$icon" />@endif<span>{{ $slot }}</span></a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>@if ($icon)<x-alt.icon :name="$icon" />@endif<span>{{ $slot }}</span></button>
@endif
