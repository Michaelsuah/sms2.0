<div data-widget-unsponsored>
    @if (! $year)
        <p class="text-sm text-ink-muted">Set up an academic year first.</p>
    @elseif ($classes->isEmpty())
        <p class="text-sm"><x-alt.icon name="circle-check" size="1rem" /> Every class of {{ $year->label }} has a Class Sponsor.</p>
    @else
        <p class="text-sm font-semibold"><x-alt.icon name="triangle-alert" size="1rem" /> {{ $classes->count() }} {{ $classes->count() === 1 ? 'class has' : 'classes have' }} no Class Sponsor in {{ $year->label }}:</p>
        <p class="text-sm">{{ $classes->pluck('name')->implode(', ') }}</p>
        <a href="{{ route('school.sponsors.index') }}" wire:navigate class="mt-2 inline-block text-sm text-brand-700 underline">Assign Class Sponsors</a>
    @endif
</div>
