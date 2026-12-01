{{-- Role dashboard (§30.2, Prompt 09). Sections and widgets come from DashboardBuilder (group, permission, scope,
     feature state); this view queries nothing. --}}
<x-alt.layout.app title="Home">
    <x-alt.page-header :title="'Welcome, '.$user->displayName()" description="You are signed in. Here is what needs your attention." />

    @if ($offerMfa)
        <x-alt.alert type="warning" title="Protect your account" class="mb-6">
            <p>Two-step login keeps your account safe even if someone learns your password.</p>
            <p class="mt-2"><a class="alt-link" href="{{ $mfaUrl }}">Set up two-step login (recommended)</a></p>
        </x-alt.alert>
    @endif

    @if ($devPlaceholders)
        <x-alt.alert type="info" title="Developer preview" class="mb-6" data-dev-placeholders>
            Widgets marked "Coming in Prompt NN" are placeholders for modules not built yet. They are hidden outside the local environment.
        </x-alt.alert>
    @endif

    @forelse ($sections as $section)
        <section aria-labelledby="group-{{ $section['group']->value }}" class="mb-8" data-dashboard-group="{{ $section['group']->value }}">
            <h2 id="group-{{ $section['group']->value }}" class="mb-3 text-xl font-semibold text-ink">{{ $section['group']->label() }}</h2>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($section['widgets'] as $widget)
                    <x-alt.dashboard.widget :widget="$widget" />
                @endforeach
            </div>
        </section>
    @empty
        <x-alt.empty-state icon="layout-dashboard" title="Nothing to show here yet" class="mb-8" data-dashboard-empty
            description="Your tools will appear here as your school switches on its modules. If something you need is missing, ask your administrator." />
    @endforelse

    <section aria-labelledby="account-heading" class="mb-8" data-dashboard-account>
        <h2 id="account-heading" class="mb-3 text-xl font-semibold text-ink">Your account</h2>
        <div class="grid gap-4 md:grid-cols-2">
            <x-alt.card title="Sign-in security" :heading-level="3">
                <p class="mb-3 flex flex-wrap items-center gap-2 text-base">Two-step login:
                    @if ($offerMfa)<x-alt.badge status="warning">Not set up</x-alt.badge>@else<x-alt.badge status="success">On</x-alt.badge>@endif
                </p>
                <x-alt.button :href="$sessionsUrl" variant="secondary" icon="monitor-smartphone">Where you are signed in</x-alt.button>
            </x-alt.card>
        </div>
    </section>
</x-alt.layout.app>
