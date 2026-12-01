{{-- Breadcrumbs (§30.2). items: list of [label, url|null]; the last item is the current page. --}}
@props(['items' => []])
<nav aria-label="Breadcrumb" data-print="hide" {{ $attributes }}>
    <ol class="flex flex-wrap items-center gap-1 text-sm text-ink-muted">
        @foreach ($items as $i => [$label, $url])
            <li class="flex items-center gap-1">
                @if ($i > 0)<x-alt.icon name="chevron-right" size="1em" />@endif
                @php($url = \App\View\SafeUrl::href($url))
                @if ($url && ! $loop->last)
                    <a href="{{ $url }}" class="alt-link font-medium">{{ $label }}</a>
                @else
                    <span @if ($loop->last) aria-current="page" @endif class="font-medium text-ink">{{ $label }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
