<div>
    <h1 class="mb-2 text-2xl font-bold text-ink sm:text-3xl">Feature history and requests</h1>
    @include('features::partials.notice')
    <h2 class="mb-2 text-xl font-semibold">Open requests from schools</h2>
    @include('features::partials.error', ['key' => 'request'])
    <ul class="mb-6 space-y-3">
        @forelse ($requests as $q)
            <li class="rounded-control border-2 border-line bg-surface p-3">
                <strong>{{ $tenantKeys[$q->tenant_id] ?? '—' }}</strong> asks to {{ $q->requested_change }} <strong>{{ $catalog[$q->feature_key]->name ?? $q->feature_key }}</strong> ({{ $q->created_at->format('Y-m-d') }}): {{ $q->reason }}
                <input type="text" aria-label="Note to the school" wire:model="notes.{{ $q->id }}" placeholder="Note to the school" class="alt-control mt-2">
                <button type="button" class="alt-link mr-3 inline-flex min-h-touch items-center" wire:click="decide('{{ $q->id }}', true)">Approve</button>
                <button type="button" class="alt-link inline-flex min-h-touch items-center" wire:click="decide('{{ $q->id }}', false)">Decline</button>
                <a class="alt-link ml-3 inline-flex min-h-touch items-center" href="{{ route('platform.features.school', ['school' => $tenantKeys[$q->tenant_id] ?? 'x']) }}">Open the school</a>
            </li>
        @empty
            <li>No open requests.</li>
        @endforelse
    </ul>
    <h2 class="mb-2 text-xl font-semibold">History</h2>
    <div class="mb-2 grid gap-2 md:grid-cols-2">
        <div>@include('features::partials.input', ['id' => 'featureKey', 'label' => 'Feature key', 'model' => 'featureKey'])</div>
        <div>@include('features::partials.input', ['id' => 'schoolKey', 'label' => 'School key', 'model' => 'schoolKey'])</div>
    </div>
    @include('features::partials.button', ['click' => '$refresh', 'text' => 'Filter', 'secondary' => true])
    <div class="mt-3">@include('features::partials.history', ['history' => $history, 'tenantKeys' => $tenantKeys])</div>
</div>
