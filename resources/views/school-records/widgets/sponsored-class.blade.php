<div data-widget-sponsored-class>
    @if ($classes->isEmpty())
        <p class="text-sm text-ink-muted">You do not sponsor a class today.</p>
    @else
        <ul class="flex flex-col gap-1 text-sm">
            @foreach ($classes as $c)
                <li><span class="font-semibold">{{ $c['name'] }}</span> ({{ $c['level'] }}) · {{ $c['learners'] }} learners · {{ $c['primary'] ? 'Class Sponsor' : 'Assistant Sponsor' }}
                    @if ($c['primary'])
                        <span class="block text-ink-muted">You look after all grade sheets and report cards of this class.</span>
                    @elseif ($c['grants'] === [])
                        <span class="block text-ink-muted" data-assistant-grants>No grade-sheet permissions yet. Your School Administrator grants them one by one.</span>
                    @else
                        <span class="block text-ink-muted" data-assistant-grants>You may: {{ implode(', ', $c['grants']) }}.</span>
                    @endif
                </li>
            @endforeach
        </ul>
        <a href="{{ route('school.students.index') }}" wire:navigate class="mt-2 inline-block text-sm text-brand-700 underline">Class list</a>
    @endif
</div>
