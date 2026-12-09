{{-- One registry identity, as a reviewer sees it (registry data only). $learner, $schools --}}
<div class="rounded-md border border-line p-3 text-sm" data-learner="{{ $learner->learner_id }}">
    <p class="font-mono font-semibold">{{ $learner->learner_id }}</p>
    <p>{{ $learner->fullName() }} · born {{ $learner->date_of_birth->format('j M Y') }}@if ($learner->sex) · {{ $learner->sex }}@endif</p>
    @if ($learner->relationLoaded('variations') && $learner->variations->isNotEmpty())<p class="text-ink-muted">Also known as: {{ $learner->variations->pluck('full_name')->implode(', ') }}</p>@endif
    <ul class="mt-1 text-ink-muted">
        @foreach ($learner->registrations as $r)
            <li>{{ $schools[$r->school_code] ?? 'School '.$r->school_code }} — {{ $r->student_id ?? 'pending' }} ({{ $r->status }})</li>
        @endforeach
    </ul>
</div>
