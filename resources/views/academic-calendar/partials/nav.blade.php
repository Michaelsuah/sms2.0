{{-- Section links of the academic calendar screens (presentation only; each page authorizes itself). --}}
<nav aria-label="Academic set-up" class="mb-4 flex flex-wrap gap-2 text-sm">
    @foreach (['levels' => ['Levels and curriculum', 'school.academic.levels', 'layers'], 'years' => ['Academic years', 'school.academic.years', 'calendar-days'], 'corrections' => ['Corrections', 'school.academic.corrections', 'file-pen-line']] as $key => [$label, $route, $icon])
        <a href="{{ route($route) }}" wire:navigate @if ($current === $key) aria-current="page" @endif
           @class(['inline-flex min-h-11 items-center gap-1 rounded-control border px-3', 'border-brand-700 bg-brand-50 font-semibold text-brand-800' => $current === $key, 'border-line bg-surface' => $current !== $key])>
            <x-alt.icon :name="$icon" size="1rem" /> {{ $label }}
        </a>
    @endforeach
</nav>
