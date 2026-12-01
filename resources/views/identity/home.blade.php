{{-- Provisional signed-in home (Prompt 06). The menu is built per domain from permissions (Prompt 07, §16.3);
     it is presentation only. Role dashboards replace this page in Prompts 09 and 12. --}}
<x-identity::page title="Home">
    <h1 class="mb-2 text-2xl font-semibold">Welcome, {{ $user->displayName() }}</h1>
    <p class="mb-6 text-base text-slate-700">You are signed in. Your dashboard will appear here.</p>

    <nav aria-label="Main menu">
        <ul class="mb-6 space-y-3 text-base" data-menu="{{ $guard->domain() }}">
            @foreach ($menu as $item)
                @continue($item->route === $guard->homeRoute())
                <li><a class="font-semibold text-blue-800 underline" href="{{ route($item->route) }}">{{ $item->label }}</a></li>
            @endforeach
        </ul>
    </nav>

    <ul class="mb-6 space-y-3 text-base">
        @if ($offerMfa)
            <li><a class="font-semibold text-blue-800 underline" href="{{ route($guard->route('mfa.enrol')) }}">Set up two-step login (recommended)</a></li>
        @endif
    </ul>

    @if ($switchTo)
        <form method="POST" action="{{ route($guard->route('switch-domain')) }}" class="mb-4">@csrf
            @include('identity::partials.button', ['text' => $switchTo === 'governance' ? 'Switch to school reporting (governance)' : 'Switch to my school', 'secondary' => true])
        </form>
    @endif

    <form method="POST" action="{{ route($guard->route('logout')) }}">@csrf
        @include('identity::partials.button', ['text' => 'Sign out', 'secondary' => true])
    </form>
</x-identity::page>
