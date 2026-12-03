<div>
    <x-alt.page-header title="Deletion requests" description="Permanent deletion is never automatic: two different approvers (a Platform Super Administrator and a holder of approve tenant deletion) decide, never the requester (§9.10.8, D-21)."
        :breadcrumbs="[['Platform console', route('platform.console.schools')], ['Deletion requests', null]]" />
    <x-alt.card>
        <ul class="flex flex-col gap-2 text-sm" data-deletion-requests>
            @forelse ($requests as $r)
                <li wire:key="dr-{{ $r->id }}"><a class="alt-link" href="{{ route('platform.console.deletion', ['request' => $r->id]) }}">School {{ $r->tenant->school_code }}</a>
                    · {{ ucfirst(str_replace('_', ' ', $r->status)) }} · scheduled {{ $r->scheduled_deletion_at->setTimezone('Africa/Monrovia')->format('j M Y') }}</li>
            @empty
                <li class="text-ink-muted">No deletion requests.</li>
            @endforelse
        </ul>
    </x-alt.card>
</div>
