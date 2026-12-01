{{-- Loading placeholder for lazy widgets (§24.1 lazy loading). Announced once as "Loading". --}}
@props(['lines' => 3, 'label' => 'Loading'])
<div role="status" aria-live="polite" {{ $attributes->merge(['class' => 'space-y-3']) }} data-skeleton>
    <span class="sr-only">{{ $label }}…</span>
    @for ($i = 0; $i < $lines; $i++)
        <div aria-hidden="true" class="h-4 animate-pulse rounded bg-neutral-bg {{ ['w-full', 'w-5/6', 'w-2/3', 'w-11/12', 'w-3/5'][$i % 5] }}"></div>
    @endfor
</div>
