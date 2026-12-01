{{-- Guided setup checklist (§30.3): progress in words and as a bar, each step with its status as text + icon, and
     a "do this next" action. steps: from SetupChecklist::stepsFor(); progress: ['done','total','percent']. --}}
@props(['steps' => [], 'progress' => ['done' => 0, 'total' => 0, 'percent' => 0], 'next' => null])
<div class="space-y-4" data-setup-checklist>
    <div>
        <p class="text-base font-semibold text-ink" id="setup-progress-label">{{ $progress['done'] }} of {{ $progress['total'] }} steps done</p>
        <div class="mt-2 h-3 w-full overflow-hidden rounded-full bg-neutral-bg" role="progressbar" aria-labelledby="setup-progress-label"
             aria-valuemin="0" aria-valuemax="{{ $progress['total'] }}" aria-valuenow="{{ $progress['done'] }}">
            <div class="h-full rounded-full bg-success-line {{ ['w-0', 'w-1/12', 'w-2/12', 'w-3/12', 'w-4/12', 'w-5/12', 'w-6/12', 'w-7/12', 'w-8/12', 'w-9/12', 'w-10/12', 'w-11/12', 'w-full'][intdiv($progress['percent'] * 12, 100)] }}"></div>
        </div>
    </div>

    @if ($next)
        <div class="rounded-control border-2 border-brand-200 bg-brand-50 p-4" data-setup-next="{{ $next['key'] }}">
            <p class="text-sm font-semibold uppercase tracking-wide text-brand-800">Do this next</p>
            <p class="text-lg font-semibold text-ink">{{ $next['title'] }}</p>
            <p class="text-base text-ink">{{ $next['description'] }}</p>
            <div class="mt-3">
                @if ($next['url'])
                    <x-alt.button :href="$next['url']" icon-right="arrow-right">Start: {{ $next['title'] }}</x-alt.button>
                @elseif ($next['availableLater'])
                    <p class="text-sm text-ink-muted">This step will open here when its screens are added to your school.</p>
                @else
                    <p class="text-sm text-ink-muted">Ask the person who manages this in your school to do this step.</p>
                @endif
            </div>
        </div>
    @else
        <x-alt.alert type="success" title="Setup complete">Every setup step is done.</x-alt.alert>
    @endif

    <ol class="divide-y divide-line">
        @foreach ($steps as $i => $step)
            <li class="flex items-start gap-3 py-3" data-setup-step="{{ $step['key'] }}" data-done="{{ $step['done'] ? 'true' : 'false' }}">
                <span @class(['mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full border-2 text-sm font-bold',
                    'border-success-line bg-success-bg text-success-fg' => $step['done'],
                    'border-line-strong bg-surface text-ink-muted' => ! $step['done']])>
                    @if ($step['done'])<x-alt.icon name="check" size="1rem" />@else{{ $i + 1 }}@endif
                </span>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-ink">{{ $step['title'] }}</p>
                    <p class="text-sm text-ink-muted">{{ $step['description'] }}</p>
                </div>
                <x-alt.badge :status="$step['done'] ? 'success' : 'neutral'">{{ $step['done'] ? 'Done' : 'Not done' }}</x-alt.badge>
            </li>
        @endforeach
    </ol>
</div>
