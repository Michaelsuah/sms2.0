{{-- Progress through steps. steps: list of ['label' => ..., 'status' => done|current|upcoming]. Text states each status. --}}
@props(['steps' => [], 'label' => 'Progress'])
<nav aria-label="{{ $label }}" {{ $attributes }}>
    <ol class="flex flex-col gap-3 sm:flex-row sm:gap-0">
        @foreach ($steps as $i => $step)
            @php($status = $step['status'] ?? 'upcoming')
            <li class="flex flex-1 items-center gap-2" @if ($status === 'current') aria-current="step" @endif data-step-status="{{ $status }}">
                <span @class([
                    'flex size-8 shrink-0 items-center justify-center rounded-full border-2 text-sm font-bold',
                    'border-success-line bg-success-bg text-success-fg' => $status === 'done',
                    'border-brand-700 bg-brand-700 text-white' => $status === 'current',
                    'border-line-strong bg-surface text-ink-muted' => $status === 'upcoming',
                ])>@if ($status === 'done')<x-alt.icon name="check" size="1rem" />@else{{ $i + 1 }}@endif</span>
                <span class="text-sm">
                    <span class="font-semibold text-ink">{{ $step['label'] }}</span>
                    <span class="block text-ink-muted">{{ ['done' => 'Done', 'current' => 'Current step', 'upcoming' => 'Not started'][$status] }}</span>
                </span>
                @unless ($loop->last)<span aria-hidden="true" class="mx-2 hidden h-0.5 flex-1 bg-line sm:block"></span>@endunless
            </li>
        @endforeach
    </ol>
</nav>
