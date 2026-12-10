<div data-widget-my-lessons>
    @if ($lessons->isEmpty())
        <p class="text-sm text-ink-muted">No lessons for you today.</p>
    @else
        <ul class="flex flex-col gap-1 text-sm">
            @foreach ($lessons as $l)
                <li><span class="font-mono">{{ $l->slot->timeRange() }}</span> · <span class="font-semibold">{{ $l->subject->name }}</span> · {{ $l->section->name }}{{ $l->room ? ' · '.$l->room->name : '' }}</li>
            @endforeach
        </ul>
    @endif
    <a href="{{ route('school.timetable.index') }}" wire:navigate class="mt-2 inline-block text-sm text-brand-700 underline">My timetable</a>
</div>
