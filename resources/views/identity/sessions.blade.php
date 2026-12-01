<x-identity::page title="Where you are signed in">
    <x-alt.page-header title="Where you are signed in" :breadcrumbs="[['Home', route($guard->homeRoute())], ['Where you are signed in', null]]"
        description="If you see a session you do not recognise, sign out the others and change your password." />
    <ul class="mb-6 space-y-3" data-sessions>
        @foreach ($sessions as $session)
            <li class="rounded-card border border-line bg-surface p-4 shadow-card">
                <p class="flex flex-wrap items-center gap-2 text-base font-semibold text-ink">
                    <x-alt.icon name="monitor-smartphone" />{{ $session->user_agent_summary ?? 'Unknown device' }}
                    @if ($session->getKey() === $current)<x-alt.badge status="info" icon="circle-check">This session</x-alt.badge>@endif
                </p>
                <p class="text-sm text-ink-muted">Signed in {{ $session->started_at->diffForHumans() }} · last active {{ $session->last_activity_at->diffForHumans() }}</p>
            </li>
        @endforeach
    </ul>
    <form method="POST" action="{{ route($guard->route('sessions.others')) }}" class="max-w-sm">@csrf
        <x-alt.button type="submit" icon="log-out">Sign out all other sessions</x-alt.button>
    </form>
</x-identity::page>
