{{-- Card: a titled content block. Named slots: actions (top right), footer. --}}
@props(['title' => null, 'description' => null, 'padded' => true, 'headingLevel' => 2])
<section {{ $attributes->merge(['class' => 'rounded-card border border-line bg-surface shadow-card']) }}>
    @if ($title || isset($actions))
        <header class="flex flex-wrap items-start justify-between gap-3 border-b border-line px-4 py-3 sm:px-5">
            <div class="min-w-0">
                @if ($title)<h{{ $headingLevel }} class="text-lg font-semibold text-ink">{{ $title }}</h{{ $headingLevel }}>@endif
                @if ($description)<p class="text-sm text-ink-muted">{{ $description }}</p>@endif
            </div>
            @isset($actions)<div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>@endisset
        </header>
    @endif
    <div @class(['px-4 py-4 sm:px-5' => $padded])>{{ $slot }}</div>
    @isset($footer)<footer class="border-t border-line px-4 py-3 sm:px-5">{{ $footer }}</footer>@endisset
</section>
