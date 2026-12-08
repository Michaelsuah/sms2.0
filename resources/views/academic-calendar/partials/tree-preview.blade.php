{{-- Read-only preview tree (§9.11.2 layout): final examinations are shown apart from the periods, with their own icon. --}}
@php($depth = $depth ?? 0)
@if ($depth === 0)<p class="font-semibold">Academic year {{ $yearLabel }}</p>@endif
<ul @class(['ml-3 border-l-2 border-line pl-3 sm:ml-5']) role="list">
    @foreach ($nodes as $node)
        <li class="py-0.5" data-preview-node>
            <span class="inline-flex items-center gap-1">
                <x-alt.icon :name="$depth === count($levels) - 1 ? 'calendar' : 'folder'" size="1em" />
                <span>{{ $node['label'] }}</span>
                <span class="text-xs text-ink-muted">({{ $levels[$depth] ?? '' }}@if ($node['starts_on']), {{ \Carbon\CarbonImmutable::parse($node['starts_on'])->format('j M') }}@if ($node['ends_on']) – {{ \Carbon\CarbonImmutable::parse($node['ends_on'])->format('j M Y') }}@endif @endif)</span>
            </span>
            @if ($node['children'])
                @include('academic-calendar::partials.tree-preview', ['nodes' => $node['children'], 'levels' => $levels, 'depth' => $depth + 1, 'yearLabel' => $yearLabel, 'exam' => null])
            @endif
            @if ($node['final_exam'])
                <ul class="ml-3 border-l-2 border-dashed border-line-strong pl-3 sm:ml-5" role="list">
                    <li class="py-0.5 font-semibold" data-preview-exam><span class="inline-flex items-center gap-1"><x-alt.icon name="file-check" size="1em" /> {{ $node['final_exam']['label'] }} <span class="text-xs font-normal text-ink-muted">(final examination, not a period)</span></span></li>
                </ul>
            @endif
        </li>
    @endforeach
</ul>
