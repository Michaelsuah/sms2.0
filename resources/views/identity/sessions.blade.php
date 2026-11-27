<x-identity::page title="Where you are signed in">
    <h1 class="mb-2 text-2xl font-semibold">Where you are signed in</h1>
    <p class="mb-4 text-base text-slate-700">If you see a session you do not recognise, sign out the others and change your password.</p>
    <ul class="mb-6 space-y-3">
        @foreach ($sessions as $session)
            <li class="rounded-md border-2 border-slate-300 bg-white p-3 text-base">
                <span class="block font-semibold">{{ $session->user_agent_summary ?? 'Unknown device' }}
                    @if ($session->getKey() === $current) <span class="ml-1 rounded bg-slate-800 px-2 py-0.5 text-sm text-white">This session</span> @endif
                </span>
                <span class="block text-sm text-slate-700">Signed in {{ $session->started_at->diffForHumans() }} · last active {{ $session->last_activity_at->diffForHumans() }}</span>
            </li>
        @endforeach
    </ul>
    <form method="POST" action="{{ route($guard->route('sessions.others')) }}" class="mb-4">@csrf
        @include('identity::partials.button', ['text' => 'Sign out all other sessions'])
    </form>
    <p class="text-base"><a class="font-semibold text-blue-800 underline" href="{{ route($guard->homeRoute()) }}">Back</a></p>
</x-identity::page>
