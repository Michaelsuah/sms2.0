{{-- Pagination for Laravel paginators: links by default; inside Livewire call ->links('components.alt.pagination',
     ['livewire' => true]) for wire:click buttons. Shows "Page X of Y" in
     words; previous/next buttons are 44px targets. Registered as the default paginator view (AppServiceProvider). --}}
@if ($paginator->hasPages())
    @php
        $livewire = (bool) ($livewire ?? false);
        $pageName = $paginator->getPageName();
        $current = $paginator->currentPage();
        $last = method_exists($paginator, 'lastPage') ? $paginator->lastPage() : null;
        $btn = 'inline-flex min-h-touch min-w-touch items-center justify-center gap-1 rounded-control border-2 border-line-strong bg-surface px-3 text-base font-semibold text-ink hover:bg-neutral-bg';
        $off = 'inline-flex min-h-touch min-w-touch items-center justify-center gap-1 rounded-control border-2 border-line bg-neutral-bg px-3 text-base font-semibold text-ink-muted';
    @endphp
    <nav aria-label="Pages" class="flex flex-wrap items-center justify-between gap-3" data-pagination>
        <p class="text-sm text-ink-muted">
            @if ($last) Page <span class="font-semibold text-ink">{{ $current }}</span> of <span class="font-semibold text-ink">{{ $last }}</span>
                @if (method_exists($paginator, 'total')) · {{ number_format($paginator->total()) }} {{ $paginator->total() === 1 ? 'record' : 'records' }}@endif
            @else Page {{ $current }} @endif
        </p>
        <ul class="flex flex-wrap items-center gap-2">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="{{ $off }}" aria-disabled="true"><x-alt.icon name="chevron-left" /><span>Previous</span></span>
                @elseif ($livewire)
                    <button type="button" class="{{ $btn }}" wire:click="previousPage('{{ $pageName }}')" wire:loading.attr="disabled" rel="prev"><x-alt.icon name="chevron-left" /><span>Previous</span></button>
                @else
                    <a class="{{ $btn }}" href="{{ $paginator->previousPageUrl() }}" rel="prev"><x-alt.icon name="chevron-left" /><span>Previous</span></a>
                @endif
            </li>
            @isset($elements)
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <li class="hidden sm:block"><span class="px-2 text-ink-muted">…</span></li>
                    @elseif (is_array($element))
                        @foreach ($element as $page => $url)
                            <li class="hidden sm:block">
                                @if ($page === $current)
                                    <span aria-current="page" class="inline-flex min-h-touch min-w-touch items-center justify-center rounded-control border-2 border-brand-700 bg-brand-700 px-3 font-semibold text-white"><span class="sr-only">Page </span>{{ $page }}</span>
                                @elseif ($livewire)
                                    <button type="button" class="{{ $btn }}" wire:click="gotoPage({{ $page }}, '{{ $pageName }}')"><span class="sr-only">Page </span>{{ $page }}</button>
                                @else
                                    <a class="{{ $btn }}" href="{{ $url }}"><span class="sr-only">Page </span>{{ $page }}</a>
                                @endif
                            </li>
                        @endforeach
                    @endif
                @endforeach
            @endisset
            <li>
                @if (! $paginator->hasMorePages())
                    <span class="{{ $off }}" aria-disabled="true"><span>Next</span><x-alt.icon name="chevron-right" /></span>
                @elseif ($livewire)
                    <button type="button" class="{{ $btn }}" wire:click="nextPage('{{ $pageName }}')" wire:loading.attr="disabled" rel="next"><span>Next</span><x-alt.icon name="chevron-right" /></button>
                @else
                    <a class="{{ $btn }}" href="{{ $paginator->nextPageUrl() }}" rel="next"><span>Next</span><x-alt.icon name="chevron-right" /></a>
                @endif
            </li>
        </ul>
    </nav>
@endif
