{{-- Timeline / recent activity (§30.2). items: list of ['title', 'time' (display text), 'description'?, 'icon'?]. --}}
@props(['items' => [], 'label' => 'Recent activity'])
<ol aria-label="{{ $label }}" {{ $attributes->merge(['class' => 'relative space-y-4 border-l-2 border-line pl-6']) }}>
    @foreach ($items as $item)
        <li class="relative">
            <span class="absolute -left-[2.15rem] flex size-7 items-center justify-center rounded-full border-2 border-line bg-surface text-brand-700"><x-alt.icon :name="$item['icon'] ?? 'circle-dot'" size="0.9rem" /></span>
            <p class="font-semibold text-ink">{{ $item['title'] }}</p>
            <p class="text-sm text-ink-muted">{{ $item['time'] }}</p>
            @if (! empty($item['description']))<p class="text-base text-ink">{{ $item['description'] }}</p>@endif
        </li>
    @endforeach
</ol>
